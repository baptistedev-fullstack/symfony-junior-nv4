<?php

namespace App\Tests;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\PhotoImporter;
use App\Photo\Visibility;
use App\Repository\PhotoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Albums, photos et connexion pour les tests du site ; à utiliser dans un WebTestCase.
 *
 * Le client redémarre le noyau avant chaque requête : chaque aide reprend les services du conteneur courant.
 */
trait GalleryTrait
{
    use StorageTrait;

    /** Une requête du site lui-même : le jeton CSRF sans état des formulaires l'exige. */
    private const array SAME_ORIGIN = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];

    private static int $imageWidth = 40;

    private function createAlbum(string $title = 'Bord de mer', Visibility $visibility = Visibility::Public, ?string $slug = null): Album
    {
        $album = new Album($title, $slug ?? strtolower(str_replace(' ', '-', $title)), $visibility, new DatePoint('2027-01-04 10:00 UTC'));
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($album);
        $entityManager->flush();

        return $album;
    }

    /**
     * Ajoute une photo par PhotoImporter, comme le formulaire : une image différente à chaque appel.
     */
    private function addPhoto(Album $album, ?string $caption = null): Photo
    {
        $album = static::getContainer()->get(EntityManagerInterface::class)->find(Album::class, $album->getId());
        \assert($album instanceof Album);

        return static::getContainer()->get(PhotoImporter::class)->import($album, new \SplFileInfo(ImageFactory::jpeg(++self::$imageWidth, 30)), $caption);
    }

    private function logIn(KernelBrowser $client): void
    {
        $provider = static::getContainer()->get('security.user.provider.concrete.photographer');
        \assert($provider instanceof UserProviderInterface);
        $client->loginUser($provider->loadUserByIdentifier('photographe'));
    }

    /**
     * Envoie le formulaire d'envoi de photos, avec le jeton CSRF sans état.
     *
     * @param list<UploadedFile>    $files
     * @param array<string, string> $server
     */
    private function upload(KernelBrowser $client, string $slug, array $files, string $caption = '', array $server = self::SAME_ORIGIN): void
    {
        $client->request('POST', '/gestion/albums/'.$slug.'/photos', [
            'photo_upload' => ['caption' => $caption, '_token' => 'csrf-token'],
        ], ['photo_upload' => ['photos' => $files]], $server);
    }

    private function uploadedFile(string $path, string $name = 'photo.jpg', int $error = \UPLOAD_ERR_OK): UploadedFile
    {
        return new UploadedFile($path, $name, null, $error, true);
    }

    private function countPhotos(): int
    {
        return static::getContainer()->get(PhotoRepository::class)->count();
    }

    private function clearRateLimits(): void
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
    }
}
