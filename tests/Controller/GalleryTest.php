<?php

namespace App\Tests\Controller;

use App\Photo\Visibility;
use App\Tests\GalleryTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class GalleryTest extends WebTestCase
{
    use GalleryTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->resetStorage();
    }

    public function testVisitorSeesOnlyPublicAlbums(): void
    {
        $this->createAlbum('Bord de mer');
        $this->createAlbum('Famille', Visibility::Private);

        $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Galerie');
        $this->assertSelectorTextContains('main', 'Bord de mer');
        $this->assertSelectorTextNotContains('main', 'Famille');
        $this->assertSelectorTextNotContains('main', 'Album privé');

        $this->logIn($this->client);
        $this->client->request('GET', '/');

        $this->assertSelectorTextContains('main', 'Bord de mer');
        $this->assertSelectorTextContains('main', 'Famille');
        $this->assertSelectorTextContains('main', 'Album privé');
    }

    public function testPrivateAlbumIsNotFoundForVisitor(): void
    {
        $album = $this->createAlbum('Famille', Visibility::Private);
        $photo = $this->addPhoto($album);

        foreach (['/albums/famille', '/photos/'.$photo->getId()] as $url) {
            $this->client->request('GET', $url);
            // La même réponse qu'une adresse inconnue : rien ne dit que l'album existe.
            $this->assertResponseStatusCodeSame(404, $url);
            $this->assertSelectorTextSame('h1', 'Cette page n\'existe pas.');
        }

        $this->logIn($this->client);
        foreach (['/albums/famille', '/photos/'.$photo->getId()] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
            $this->assertSelectorTextContains('main', 'Album privé');
        }
    }

    public function testImagesHaveSizeAndAlt(): void
    {
        $album = $this->createAlbum('Bord de mer');
        $first = $this->addPhoto($album, 'Le phare');
        $second = $this->addPhoto($album);

        $images = $this->client->request('GET', '/albums/bord-de-mer')->filter('main img');

        $this->assertCount(2, $images);
        foreach ([$first, $second] as $index => $photo) {
            $image = $images->eq($index);
            $this->assertSame('/fichiers/'.$photo->getId().'/small', $image->attr('src'));
            $this->assertSame((string) $photo->getWidth(), $image->attr('width'));
            $this->assertSame((string) $photo->getHeight(), $image->attr('height'));
            $this->assertSame('lazy', $image->attr('loading'));
        }
        $this->assertSame('Le phare', $images->eq(0)->attr('alt'));
        $this->assertSame('Photo 2 de l\'album Bord de mer', $images->eq(1)->attr('alt'));

        $image = $this->client->request('GET', '/photos/'.$second->getId())->filter('main img');
        $this->assertSame('/fichiers/'.$second->getId().'/large', $image->attr('src'));
        $this->assertSame('Photo 2 de l\'album Bord de mer', $image->attr('alt'));
        $this->assertSame((string) $second->getWidth(), $image->attr('width'));
        $this->assertSame((string) $second->getHeight(), $image->attr('height'));
        // Aucune adresse ne mène au stockage : toute image passe par le contrôleur des fichiers.
        $this->assertStringNotContainsString('var/', (string) $this->client->getResponse()->getContent());
    }

    public function testCaptionIsShownAsText(): void
    {
        $caption = '<img src=x onerror=alert(1)>';
        $album = $this->createAlbum('Bord de mer');
        $photo = $this->addPhoto($album, $caption);

        foreach (['/albums/bord-de-mer', '/photos/'.$photo->getId()] as $url) {
            $crawler = $this->client->request('GET', $url);
            $this->assertCount(0, $crawler->filter('img[src="x"]'), $url);
        }
        $this->assertSelectorTextContains('figcaption', $caption);
    }

    public function testEmptyAlbumSaysSo(): void
    {
        $this->createAlbum('Bord de mer');

        $this->client->request('GET', '/albums/bord-de-mer');

        $this->assertSelectorTextSame('h1', 'Bord de mer');
        $this->assertSelectorTextContains('main', 'Aucune photo pour l\'instant.');
    }

    public function testUnknownAlbumOrPhotoIsNotFound(): void
    {
        foreach (['/albums/inconnu', '/photos/01937e6a-1c2b-7d3e-8f4a-5b6c7d8e9f00', '/photos/x'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, $url);
        }
    }
}
