<?php

namespace App\Tests\Controller;

use App\Entity\Photo;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Tests\GalleryTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PhotoFileTest extends WebTestCase
{
    use GalleryTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->resetStorage();
    }

    #[DataProvider('sizes')]
    public function testPublicFileHeaders(string $size, string $type): void
    {
        $photo = $this->addPhoto($this->createAlbum());
        $id = $photo->getId()->toRfc4122();

        $this->client->request('GET', '/fichiers/'.$id.'/'.$size);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', $type);
        $this->assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $this->assertResponseHeaderSame('Content-Security-Policy', "default-src 'none'");
        $this->assertResponseHeaderSame('Content-Disposition', 'inline; filename='.$id.'.'.('image/jpeg' === $type ? 'jpg' : 'webp'));
        $this->assertResponseHeaderSame('Cache-Control', 'max-age=86400, public');
        $this->assertResponseHasHeader('ETag');
        $this->assertResponseHasHeader('Last-Modified');
        $this->assertSame(file_get_contents($this->path($photo, $size)), $this->content());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sizes(): iterable
    {
        yield 'original' => ['original', 'image/jpeg'];
        yield 'petite miniature' => ['small', 'image/webp'];
        yield 'grande miniature' => ['large', 'image/webp'];
    }

    public function testPrivateFileIsNotFoundForVisitorAndNotCachedForOwner(): void
    {
        $photo = $this->addPhoto($this->createAlbum('Famille', Visibility::Private));
        $url = '/fichiers/'.$photo->getId().'/small';

        $this->client->request('GET', $url);
        $this->assertResponseStatusCodeSame(404);
        $this->assertStringNotContainsString('RIFF', $this->content());

        $this->logIn($this->client);
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Cache-Control', 'no-store, private');
        $this->assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }

    #[DataProvider('unknownPaths')]
    public function testUnknownSizeOrIdIsNotFound(string $path): void
    {
        $photo = $this->addPhoto($this->createAlbum());

        $this->client->request('GET', str_replace('{id}', $photo->getId()->toRfc4122(), $path));

        $this->assertResponseStatusCodeSame(404);
        $this->assertSelectorTextSame('h1', 'Cette page n\'existe pas.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownPaths(): iterable
    {
        yield 'identifiant qui n\'est pas un UUID' => ['/fichiers/x/small'];
        yield 'UUID v4' => ['/fichiers/9b2f6c1e-3d4a-4b5c-8d6e-7f8091a2b3c4/small'];
        yield 'UUID v7 inconnu' => ['/fichiers/01937e6a-1c2b-7d3e-8f4a-5b6c7d8e9f00/small'];
        yield 'taille inconnue' => ['/fichiers/{id}/huge'];
        yield 'remontée de dossier' => ['/fichiers/{id}/../../.env'];
        yield 'remontée encodée' => ['/fichiers/{id}/..%2F..%2F.env'];
    }

    public function testSecondRequestCanBeNotModified(): void
    {
        $photo = $this->addPhoto($this->createAlbum());
        $url = '/fichiers/'.$photo->getId().'/small';
        $this->client->request('GET', $url);
        $etag = $this->client->getResponse()->headers->get('ETag');
        $this->assertNotNull($etag);

        $this->client->request('GET', $url, server: ['HTTP_IF_NONE_MATCH' => $etag]);

        $this->assertResponseStatusCodeSame(304);
        $this->assertSame('', $this->content());
    }

    public function testMissingFileIsNotFoundAndLogged(): void
    {
        $photo = $this->addPhoto($this->createAlbum());
        unlink($this->path($photo, 'original'));
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->lines[] = $level.' '.$message.' '.json_encode($context);
            }
        };
        // Un noyau neuf : celui du début du test a déjà créé son journal, qu'on ne peut plus remplacer.
        static::ensureKernelShutdown();
        $this->client = static::createClient();
        static::getContainer()->set('logger', $logger);

        $this->client->request('GET', '/fichiers/'.$photo->getId().'/original');

        $this->assertResponseStatusCodeSame(404);
        $warnings = preg_grep('/^warning .*'.$photo->getId().'/', $logger->lines);
        $this->assertCount(1, $warnings ?: [], implode("\n", $logger->lines));
    }

    private function path(Photo $photo, string $size): string
    {
        $storage = static::getContainer()->get(PhotoStorage::class);

        return 'original' === $size ? $storage->originalPath($photo) : $storage->thumbnailPath($photo, ThumbnailSize::from($size));
    }

    /**
     * Le corps d'une BinaryFileResponse n'est pas gardé par le client : on le lit dans la réponse interne.
     */
    private function content(): string
    {
        return (string) $this->client->getInternalResponse()->getContent();
    }
}
