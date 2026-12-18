<?php

namespace App\Tests\Controller;

use App\Entity\Album;
use App\Photo\Visibility;
use App\Repository\AlbumRepository;
use App\Tests\GalleryTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AlbumCreationTest extends WebTestCase
{
    use GalleryTrait;

    private const string URL = '/gestion/albums/nouveau';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->logIn($this->client);
    }

    public function testCreateAlbumThenUploadPage(): void
    {
        $this->client->request('GET', self::URL);
        $this->client->submitForm('Créer l\'album', ['album[title]' => ' Été à Noirmoutier ', 'album[visibility]' => 'private']);

        $this->assertResponseRedirects('/gestion/albums/ete-a-noirmoutier/photos', 303);
        $album = $this->findAlbum('ete-a-noirmoutier');
        $this->assertSame('Été à Noirmoutier', $album->getTitle());
        $this->assertSame(Visibility::Private, $album->getVisibility());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('h1', 'Été à Noirmoutier');
    }

    public function testTakenSlugGetsANumber(): void
    {
        $this->createAlbum('Bord de mer');
        $this->createAlbum('Bord de mer 2', slug: 'bord-de-mer-2');

        $this->client->request('GET', self::URL);
        $this->client->submitForm('Créer l\'album', ['album[title]' => 'Bord de mer', 'album[visibility]' => 'public']);

        $this->assertResponseRedirects('/gestion/albums/bord-de-mer-3/photos', 303);
    }

    public function testTitleWithoutLettersStillGetsASlug(): void
    {
        $this->client->request('GET', self::URL);
        $this->client->submitForm('Créer l\'album', ['album[title]' => '🌊 !!', 'album[visibility]' => 'public']);

        $this->assertResponseRedirects('/gestion/albums/album/photos', 303);
    }

    public function testTitleIsRequiredAndLinkedToItsField(): void
    {
        $this->client->request('GET', self::URL);
        $crawler = $this->client->submitForm('Créer l\'album', ['album[title]' => '   ', 'album[visibility]' => 'public']);

        $this->assertResponseStatusCodeSame(422);
        $title = $crawler->filter('input[name="album[title]"]');
        $this->assertSame('true', $title->attr('aria-invalid'));
        $this->assertSame('Erreur : Donnez un titre à l\'album.', $crawler->filter('#'.$title->attr('aria-describedby'))->text());
        $this->assertSame(0, static::getContainer()->get(AlbumRepository::class)->count());
    }

    public function testTitleIsLimitedTo120Characters(): void
    {
        $crawler = $this->client->request('GET', self::URL);
        $this->assertSame('120', $crawler->filter('input[name="album[title]"]')->attr('maxlength'));

        $this->client->submitForm('Créer l\'album', ['album[title]' => str_repeat('é', 121), 'album[visibility]' => 'public']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.form-errors', 'Le titre compte 120 caractères au plus.');
    }

    public function testVisitorIsSentToTheLoginPage(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::URL);

        $this->assertResponseRedirects('/connexion');
    }

    private function findAlbum(string $slug): Album
    {
        $album = static::getContainer()->get(AlbumRepository::class)->findOneBy(['slug' => $slug]);
        $this->assertInstanceOf(Album::class, $album);

        return $album;
    }
}
