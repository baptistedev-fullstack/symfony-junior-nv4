<?php

namespace App\Tests\Controller;

use App\Entity\Album;
use App\Photo\Visibility;
use App\Repository\AlbumRepository;
use App\Tests\GalleryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * La translittération allonge le slug (120 « œ » donnent 240 lettres) : il est coupé pour tenir dans les 140
     * caractères de la colonne, suffixe « -N » compris.
     */
    #[DataProvider('longTitles')]
    public function testLongTransliteratedTitleStillFitsTheSlugColumn(string $title): void
    {
        $this->client->request('GET', self::URL);
        $this->client->submitForm('Créer l\'album', ['album[title]' => $title, 'album[visibility]' => 'public']);

        $this->assertResponseStatusCodeSame(303);
        $albums = static::getContainer()->get(AlbumRepository::class);
        $slug = $albums->findOneBy([])?->getSlug();
        $this->assertIsString($slug);
        $this->assertLessThanOrEqual(130, \strlen($slug));
        $this->assertStringEndsNotWith('-', $slug);

        // Un second album de même titre reçoit « -2 » et tient encore dans la colonne.
        $this->client->request('GET', self::URL);
        $this->client->submitForm('Créer l\'album', ['album[title]' => $title, 'album[visibility]' => 'public']);
        $this->assertResponseStatusCodeSame(303);
        $this->assertSame(2, $albums->count());
        foreach ($albums->findAll() as $album) {
            $this->assertLessThanOrEqual(140, \strlen($album->getSlug()));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function longTitles(): iterable
    {
        yield '120 « œ »' => [str_repeat('œ', 120)];
        yield '120 caractères chinois' => [str_repeat('中', 120)];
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
