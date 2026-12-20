<?php

namespace App\Controller;

use App\Entity\Album;
use App\Entity\Photo;
use App\Form\AlbumType;
use App\Form\PhotoUploadType;
use App\Photo\PhotoImporter;
use App\Photo\PhotoRejected;
use App\Photo\PhotoStorage;
use App\Photo\Visibility;
use App\Repository\AlbumRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\String\Slugger\AsciiSlugger;

#[IsGranted('ROLE_PHOTOGRAPHER')]
final class AdminAlbumController extends AbstractController
{
    /** Longueur du slug avant le suffixe « -N » : la colonne a 140 caractères. */
    private const int SLUG_BASE_LENGTH = 130;

    #[Route('/gestion/albums/nouveau', name: 'app_admin_album_new', methods: ['GET', 'POST'])]
    public function new(Request $request, AlbumRepository $albums, EntityManagerInterface $entityManager, ClockInterface $clock): Response
    {
        $form = $this->createForm(AlbumType::class, ['visibility' => Visibility::Public]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{title: string, visibility: Visibility} $data */
            $data = $form->getData();
            $album = new Album($data['title'], $this->uniqueSlug($data['title'], $albums), $data['visibility'], DatePoint::createFromInterface($clock->now()));
            $entityManager->persist($album);
            $entityManager->flush();

            return $this->redirectToRoute('app_admin_album_upload', ['slug' => $album->getSlug()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/album/new.html.twig', ['form' => $form]);
    }

    /**
     * Les fichiers acceptés sont gardés, même si d'autres sont refusés : la page dit lesquels, par leur numéro,
     * jamais par leur nom. Au moins un refus donne 422.
     *
     * Un seul compte peut envoyer : la limite, commune à tout le site, est un garde-fou si le compte est volé.
     */
    #[Route('/gestion/albums/{slug:album}/photos', name: 'app_admin_album_upload', methods: ['GET', 'POST'])]
    #[RateLimit('photo_upload', key: 'photographe', methods: 'POST')]
    public function upload(Request $request, Album $album, PhotoImporter $importer): Response
    {
        $form = $this->createForm(PhotoUploadType::class);
        $form->handleRequest($request);
        // Un POST sans aucun champ n'est pas « soumis » pour Symfony : on le traite comme un envoi vide (422).
        if ($request->isMethod('POST') && !$form->isSubmitted()) {
            $form->submit(null);
        }

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->render('admin/album/upload.html.twig', ['album' => $album, 'form' => $form, 'added' => 0, 'refusals' => []]);
        }

        /** @var list<UploadedFile> $files */
        $files = $form->get('photos')->getData();
        $caption = $form->get('caption')->getData();
        $added = 0;
        $refusals = [];
        foreach ($files as $index => $file) {
            try {
                $importer->import($album, $file, \is_string($caption) ? $caption : null);
                ++$added;
            } catch (PhotoRejected $rejection) {
                $refusals[] = \sprintf('Fichier %d : %s', $index + 1, $rejection->getMessage());
            }
        }

        if ([] !== $refusals) {
            return $this->render('admin/album/upload.html.twig', [
                'album' => $album,
                'form' => $this->createForm(PhotoUploadType::class),
                'added' => $added,
                'refusals' => $refusals,
            ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $this->addFlash('success', 1 === $added ? '1 photo ajoutée.' : \sprintf('%d photos ajoutées.', $added));

        return $this->redirectToRoute('app_gallery_album', ['slug' => $album->getSlug()], Response::HTTP_SEE_OTHER);
    }

    /**
     * La ligne d'abord, puis les fichiers : un fichier resté sans ligne sera retiré par le nettoyage nocturne,
     * alors qu'une ligne sans fichier donnerait une image cassée.
     */
    #[Route('/gestion/photos/{id:photo}/supprimer', name: 'app_admin_photo_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['POST'])]
    #[IsCsrfTokenValid(static function (array $args): string {
        $photo = $args['photo'];
        \assert($photo instanceof Photo);

        return 'delete-photo-'.$photo->getId()->toRfc4122();
    })]
    public function deletePhoto(Photo $photo, EntityManagerInterface $entityManager, PhotoStorage $storage, LoggerInterface $logger): Response
    {
        $slug = $photo->getAlbum()->getSlug();
        $entityManager->remove($photo);
        $entityManager->flush();

        try {
            $storage->delete($photo);
        } catch (\RuntimeException $exception) {
            // La photo n'existe plus pour le site ; le fichier restant sera retiré par le nettoyage nocturne.
            $logger->warning('Fichier de la photo supprimée {photo} resté sur le disque : {error}', ['photo' => $photo->getId()->toRfc4122(), 'error' => $exception->getMessage()]);
        }

        $this->addFlash('success', 'Photo supprimée.');

        return $this->redirectToRoute('app_gallery_album', ['slug' => $slug], Response::HTTP_SEE_OTHER);
    }

    /**
     * « Été à Noirmoutier » donne ete-a-noirmoutier, puis ete-a-noirmoutier-2… si le slug est pris.
     */
    private function uniqueSlug(string $title, AlbumRepository $albums): string
    {
        // La translittération allonge le titre (120 « œ » donnent 240 lettres). On coupe à 130 : la colonne a 140
        // caractères, et le suffixe « -N » doit y tenir. Un tiret final, laissé par la coupe, est retiré.
        // truncate() doit couper net (cut: true, le défaut) : avec cut: false, un slug sans espace resterait entier.
        $base = new AsciiSlugger('fr')->slug($title)->lower()->truncate(self::SLUG_BASE_LENGTH)->trimEnd('-')->toString();
        // Un titre sans lettre ni chiffre (« 🌊 !! ») ne donne aucun slug.
        if ('' === $base) {
            $base = 'album';
        }

        $slug = $base;
        for ($number = 2; $albums->slugExists($slug); ++$number) {
            $slug = $base.'-'.$number;
        }

        return $slug;
    }
}
