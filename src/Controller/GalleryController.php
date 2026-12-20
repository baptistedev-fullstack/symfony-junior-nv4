<?php

namespace App\Controller;

use App\Entity\Album;
use App\Entity\Photo;
use App\Repository\AlbumRepository;
use App\Repository\PhotoRepository;
use App\Security\AlbumVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class GalleryController extends AbstractController
{
    public function __construct(private readonly PhotoRepository $photos)
    {
    }

    /**
     * Le voter trie les albums : la règle de visibilité n'est écrite qu'à un seul endroit.
     */
    #[Route('/', name: 'app_gallery_index', methods: ['GET'])]
    public function index(AlbumRepository $albums): Response
    {
        $visible = array_values(array_filter($albums->findNewestFirst(), fn (Album $album): bool => $this->isGranted(AlbumVoter::VIEW, $album)));

        // Une requête par album pour sa couverture : une galerie personnelle en compte peu.
        $covers = [];
        foreach ($visible as $album) {
            $covers[(int) $album->getId()] = $this->photos->findFirstInAlbum($album);
        }

        return $this->render('gallery/index.html.twig', ['albums' => $visible, 'covers' => $covers]);
    }

    #[Route('/albums/{slug:album}', name: 'app_gallery_album', methods: ['GET'])]
    #[IsGranted(AlbumVoter::VIEW, subject: 'album', statusCode: 404)]
    public function album(Album $album): Response
    {
        return $this->render('gallery/album.html.twig', ['album' => $album, 'photos' => $this->photos->findInAlbum($album)]);
    }

    #[Route('/photos/{id:photo}', name: 'app_gallery_photo', requirements: ['id' => Requirement::UUID_V7], methods: ['GET'])]
    #[IsGranted(AlbumVoter::VIEW, subject: static function (array $args): Album {
        $photo = $args['photo'];
        \assert($photo instanceof Photo);

        return $photo->getAlbum();
    }, statusCode: 404)]
    public function photo(Photo $photo): Response
    {
        return $this->render('gallery/photo.html.twig', ['photo' => $photo, 'position' => $this->photos->position($photo)]);
    }
}
