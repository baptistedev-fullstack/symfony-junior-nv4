<?php

namespace App\Photo;

use App\Entity\Album;
use App\Entity\Photo;
use App\Repository\PhotoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Validator\Constraints\File;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Sequentially;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Seule porte d'entrée des photos, pour le formulaire (UploadedFile) comme pour la commande (InputFile).
 */
class PhotoImporter
{
    private const string NOT_AN_IMAGE = 'Ce fichier n\'est pas une image JPEG, PNG ou WebP.';
    private const string TOO_HEAVY = 'Ce fichier dépasse 10 Mo.';
    private const string UNREADABLE = 'Ce fichier est vide ou abîmé.';

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly ImageProcessor $processor,
        private readonly PhotoStorage $storage,
        private readonly EntityManagerInterface $entityManager,
        private readonly PhotoRepository $photos,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Contrôle, ré-encode, écrit les fichiers, puis enregistre la photo.
     *
     * @throws PhotoRejected avec un message prêt à afficher
     */
    public function import(Album $album, \SplFileInfo $file, ?string $caption = null): Photo
    {
        $this->check($file);
        $image = $this->processor->process($file->getPathname());

        $sha256 = hash('sha256', $image->bytes);
        if (null !== $this->photos->findOneBy(['album' => $album, 'sha256' => $sha256])) {
            throw new PhotoRejected('Cette photo est déjà dans l\'album.');
        }

        $photo = new Photo($album, $image->format, $image->width, $image->height, \strlen($image->bytes), $sha256, DatePoint::createFromInterface($this->clock->now()), $caption);
        $originalPath = $this->storage->originalPath($photo);

        try {
            $this->storage->write($originalPath, $image->bytes);
            foreach (ThumbnailSize::cases() as $size) {
                $this->storage->write($this->storage->thumbnailPath($photo, $size), $this->processor->thumbnail($originalPath, $size));
            }

            $this->entityManager->persist($photo);
            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            // Pas de fichier sans ligne en base. Si la suppression échoue, l'erreur d'origine reste la plus utile :
            // le nettoyage nocturne retirera les fichiers restés sans ligne.
            try {
                $this->storage->delete($photo);
            } catch (\RuntimeException) {
            }

            throw $exception;
        }

        return $photo;
    }

    /**
     * Contrôles avant tout décodage. extensions seul vérifie aussi le type réel : un PNG nommé .jpg est refusé.
     */
    private function check(\SplFileInfo $file): void
    {
        $violations = $this->validator->validate($file, new Sequentially([
            new NotBlank(message: self::UNREADABLE),
            new File(
                maxSize: '10M',
                extensions: ['jpg', 'jpeg', 'png', 'webp'],
                notFoundMessage: self::UNREADABLE,
                notReadableMessage: self::UNREADABLE,
                maxSizeMessage: self::TOO_HEAVY,
                mimeTypesMessage: self::NOT_AN_IMAGE,
                extensionsMessage: self::NOT_AN_IMAGE,
                disallowEmptyMessage: self::UNREADABLE,
                uploadIniSizeErrorMessage: self::TOO_HEAVY,
                uploadFormSizeErrorMessage: self::TOO_HEAVY,
                // Les autres erreurs d'envoi de PHP : fichier partiel, absent, dossier temporaire manquant…
                uploadPartialErrorMessage: self::UNREADABLE,
                uploadNoFileErrorMessage: self::UNREADABLE,
                uploadNoTmpDirErrorMessage: self::UNREADABLE,
                uploadCantWriteErrorMessage: self::UNREADABLE,
                uploadExtensionErrorMessage: self::UNREADABLE,
                uploadErrorMessage: self::UNREADABLE,
            ),
            // Lit seulement l'en-tête : une image géante est refusée avant que GD ne la décode.
            new Image(
                maxPixels: 40_000_000,
                mimeTypesMessage: self::NOT_AN_IMAGE,
                sizeNotDetectedMessage: self::UNREADABLE,
                maxPixelsMessage: 'Cette image est trop grande : 40 millions de pixels au plus.',
            ),
        ]));

        if (\count($violations) > 0) {
            throw new PhotoRejected((string) $violations->get(0)->getMessage());
        }
    }
}
