<?php

namespace App\Controller;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Security\AlbumVoter;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Sert les fichiers des photos, rangés hors de public/.
 *
 * Le chemin vient toujours de PhotoStorage et de la photo chargée par son UUID, jamais d'un morceau de l'adresse.
 */
final class PhotoFileController extends AbstractController
{
    public function __construct(
        private readonly PhotoStorage $storage,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/fichiers/{id:photo}/{size}', name: 'app_photo_file', requirements: ['id' => Requirement::UUID_V7, 'size' => 'original|small|large'], methods: ['GET'])]
    #[IsGranted(AlbumVoter::VIEW, subject: static function (array $args): Album {
        $photo = $args['photo'];
        \assert($photo instanceof Photo);

        return $photo->getAlbum();
    }, statusCode: 404)]
    public function __invoke(Request $request, Photo $photo, string $size): Response
    {
        if ('original' === $size) {
            $path = $this->storage->originalPath($photo);
            $type = $photo->getFormat()->value;
        } else {
            $path = $this->storage->thumbnailPath($photo, ThumbnailSize::from($size));
            $type = 'image/webp';
        }

        if (!is_file($path)) {
            $this->logger->warning('Fichier absent du disque : photo {photo}, taille {size}.', ['photo' => $photo->getId()->toRfc4122(), 'size' => $size]);

            throw $this->createNotFoundException();
        }

        $public = Visibility::Public === $photo->getAlbum()->getVisibility();
        $response = new BinaryFileResponse($path, headers: [
            'Content-Type' => $type,
            // Le navigateur garde le type annoncé et n'exécute rien de ce qu'il recevrait.
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            // La politique de cache est décidée ici, que le photographe ait une session ou non.
            AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER => 'true',
        ], public: $public, autoEtag: true, autoLastModified: true);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, basename($path));

        if ($public) {
            $response->setMaxAge(86400);
        } else {
            // Ni le navigateur ni un proxy ne gardent la photo d'un album privé.
            $response->setPrivate();
            $response->headers->addCacheControlDirective('no-store');
        }

        $response->isNotModified($request);

        return $response;
    }
}
