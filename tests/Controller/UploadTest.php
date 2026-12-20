<?php

namespace App\Tests\Controller;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\PhotoStorage;
use App\Repository\PhotoRepository;
use App\Tests\GalleryTrait;
use App\Tests\ImageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\AbstractLogger;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class UploadTest extends WebTestCase
{
    use GalleryTrait;

    private const string URL = '/gestion/albums/bord-de-mer/photos';
    private const string EXPIRED = 'Le formulaire a expiré, réessayez.';

    private KernelBrowser $client;

    private Album $album;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->clearRateLimits();
        $this->resetStorage();
        $this->album = $this->createAlbum('Bord de mer');
        $this->logIn($this->client);
    }

    public function testUploadSeveralPhotos(): void
    {
        $crawler = $this->client->request('GET', self::URL);
        $this->assertResponseIsSuccessful();
        $this->assertSame('multipart/form-data', $crawler->filter('main form')->attr('enctype'));
        $this->assertCount(1, $crawler->filter('input[type="file"][multiple][name="photo_upload[photos][]"]'));
        $this->assertCount(1, $crawler->filter('script[src="/js/single-submit.js"][defer]'));

        $this->upload($this->client, 'bord-de-mer', [
            $this->uploadedFile(ImageFactory::jpeg(), 'un.jpg'),
            $this->uploadedFile(ImageFactory::png(), 'deux.png'),
            $this->uploadedFile(ImageFactory::webp(), 'trois.webp'),
        ], 'Vacances');

        $this->assertResponseRedirects('/albums/bord-de-mer', 303);
        $photos = static::getContainer()->get(PhotoRepository::class)->findAll();
        $this->assertCount(3, $photos);
        $this->assertSame(['Vacances'], array_values(array_unique(array_map(static fn (Photo $photo): ?string => $photo->getCaption(), $photos))));
        // Un original et deux miniatures par photo.
        $this->assertCount(9, $this->storedFiles());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('main', '3 photos ajoutées.');
    }

    public function testLyingFileIsRefusedByNumberOthersKept(): void
    {
        $this->upload($this->client, 'bord-de-mer', [
            $this->uploadedFile(ImageFactory::jpeg(), 'un.jpg'),
            $this->uploadedFile(ImageFactory::phpRenamed(), 'nom-secret.jpg'),
            $this->uploadedFile(ImageFactory::png(), 'trois.png'),
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(2, $this->countPhotos());
        $this->assertCount(6, $this->storedFiles());
        $this->assertSelectorTextContains('main', '2 photos ajoutées.');
        $this->assertSelectorTextSame('.upload-errors li', 'Fichier 2 : Ce fichier n\'est pas une image JPEG, PNG ou WebP.');
        $this->assertStringNotContainsString('nom-secret', (string) $this->client->getResponse()->getContent());
    }

    public function testSameFileTwiceInOneUploadKeepsTheFirst(): void
    {
        $path = ImageFactory::jpeg();

        $this->upload($this->client, 'bord-de-mer', [
            $this->uploadedFile($path, 'un.jpg'),
            $this->uploadedFile($path, 'deux.jpg'),
            $this->uploadedFile(ImageFactory::png(), 'trois.png'),
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.upload-errors li', 'Fichier 2 : Cette photo est déjà dans l\'album.');
        // Le troisième fichier est encore enregistré : le refus du deuxième n'a pas bloqué la suite.
        $this->assertSame(2, $this->countPhotos());
        $this->assertCount(6, $this->storedFiles());
    }

    #[DataProvider('uploadErrors')]
    public function testFailedPhpUploadIsExplained(int $error, string $message): void
    {
        $this->upload($this->client, 'bord-de-mer', [
            $this->uploadedFile(ImageFactory::jpeg(), 'un.jpg', $error),
            $this->uploadedFile(ImageFactory::png(), 'deux.png'),
        ]);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.upload-errors li', 'Fichier 1 : '.$message);
        $this->assertSelectorNotExists('.form-errors');
        $this->assertSame(1, $this->countPhotos());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function uploadErrors(): iterable
    {
        yield 'envoi partiel' => [\UPLOAD_ERR_PARTIAL, 'Ce fichier est vide ou abîmé.'];
        yield 'fichier absent' => [\UPLOAD_ERR_NO_FILE, 'Ce fichier est vide ou abîmé.'];
        yield 'dossier temporaire manquant' => [\UPLOAD_ERR_NO_TMP_DIR, 'Ce fichier est vide ou abîmé.'];
        yield 'écriture impossible' => [\UPLOAD_ERR_CANT_WRITE, 'Ce fichier est vide ou abîmé.'];
        yield 'extension PHP' => [\UPLOAD_ERR_EXTENSION, 'Ce fichier est vide ou abîmé.'];
        yield 'trop gros pour PHP' => [\UPLOAD_ERR_INI_SIZE, 'Ce fichier dépasse 10 Mo.'];
    }

    public function testPolyglotIsCleaned(): void
    {
        $this->upload($this->client, 'bord-de-mer', [$this->uploadedFile(ImageFactory::polyglot(), 'photo.jpg')]);

        $this->assertResponseRedirects('/albums/bord-de-mer', 303);
        $this->assertSame(1, $this->countPhotos());
        $this->assertStorageHasNoPhp();
    }

    public function testMoreThanTenFilesIsRefused(): void
    {
        $files = [];
        for ($i = 1; $i <= 11; ++$i) {
            $files[] = $this->uploadedFile(ImageFactory::jpeg(40 + $i), 'photo.jpg');
        }

        $this->upload($this->client, 'bord-de-mer', $files);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-errors li', 'Erreur : Envoyez 10 photos au plus à la fois.');
        $this->assertSame(0, $this->countPhotos());
        $this->assertSame([], $this->storedFiles());
    }

    public function testNoFileIsRefused(): void
    {
        $this->upload($this->client, 'bord-de-mer', []);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-errors li', 'Erreur : Choisissez au moins une photo.');
    }

    public function testTooLargeForPhpIsExplained(): void
    {
        // PHP a jeté le corps de la requête : le formulaire arrive sans champ, ni fichier, ni jeton.
        // Un octet de plus que la limite, quelle que soit sa valeur (8M sur l'hôte, 64M dans Docker).
        $this->client->request('POST', self::URL, server: ['CONTENT_LENGTH' => (string) (self::postMaxSize() + 1)] + self::SAME_ORIGIN);

        $this->assertResponseStatusCodeSame(422);
        $max = strtoupper(trim((string) \ini_get('post_max_size')));
        $this->assertSelectorTextSame('.form-errors li', 'Erreur : L\'envoi dépasse la taille permise par le serveur ('.$max.'). Envoyez moins de photos à la fois.');
        $this->assertSelectorTextNotContains('main', self::EXPIRED);
        $this->assertSame(0, $this->countPhotos());
    }

    /**
     * post_max_size en octets : « 8M » donne 8 388 608.
     */
    private static function postMaxSize(): int
    {
        $value = strtoupper(trim((string) \ini_get('post_max_size')));
        $multiplier = match (substr($value, -1)) {
            'K' => 1024,
            'M' => 1024 ** 2,
            'G' => 1024 ** 3,
            default => 1,
        };
        $bytes = (int) rtrim($value, 'KMG') * $multiplier;
        self::assertGreaterThan(0, $bytes, 'post_max_size doit avoir une limite.');

        return $bytes;
    }

    public function testVisitorCannotUpload(): void
    {
        $this->client->getCookieJar()->clear();

        $this->client->request('GET', self::URL);
        $this->assertResponseRedirects('/connexion');

        $this->upload($this->client, 'bord-de-mer', [$this->uploadedFile(ImageFactory::jpeg(), 'un.jpg')]);
        $this->assertResponseRedirects('/connexion');
        $this->assertSame(0, $this->countPhotos());
        $this->assertSame([], $this->storedFiles());
    }

    public function testForgedRequestIsRefused(): void
    {
        $this->upload($this->client, 'bord-de-mer', [$this->uploadedFile(ImageFactory::jpeg(), 'un.jpg')], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextSame('.form-errors[role="alert"] li', 'Erreur : '.self::EXPIRED);
        $this->assertSame(0, $this->countPhotos());
    }

    public function testUnknownAlbumIsNotFound(): void
    {
        $this->client->request('GET', '/gestion/albums/inconnu/photos');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testUploadsAreLimited(): void
    {
        for ($i = 1; $i <= 30; ++$i) {
            $this->upload($this->client, 'bord-de-mer', []);
            $this->assertResponseStatusCodeSame(422);
        }

        $this->upload($this->client, 'bord-de-mer', [$this->uploadedFile(ImageFactory::jpeg(), 'un.jpg')]);

        $this->assertResponseStatusCodeSame(429);
        $this->assertSelectorTextSame('h1', 'Trop d\'envois.');
        $this->assertSame(0, $this->countPhotos());
        // La page du formulaire reste lisible.
        $this->client->request('GET', self::URL);
        $this->assertResponseIsSuccessful();
    }

    public function testDeletePhotoRemovesItsFiles(): void
    {
        $photo = $this->addPhoto($this->album);
        $kept = $this->addPhoto($this->album);
        $url = '/photos/'.$photo->getId();

        // Sans le bon jeton, rien n'est supprimé.
        $this->client->request('POST', '/gestion/photos/'.$photo->getId().'/supprimer', ['_token' => 'faux'], server: self::SAME_ORIGIN);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame(2, $this->countPhotos());

        $this->client->request('GET', $url);
        $this->client->submitForm('Supprimer cette photo');

        $this->assertResponseRedirects('/albums/bord-de-mer', 303);
        $this->assertSame(1, $this->countPhotos());
        $this->assertCount(3, $this->storedFiles());
        foreach ($this->storedFiles() as $file) {
            $this->assertStringContainsString($kept->getId()->toRfc4122(), $file);
        }
    }

    /**
     * La ligne est déjà supprimée : un fichier impossible à effacer ne doit pas donner une page 500.
     * Le nettoyage nocturne le retirera ; le journal dit lequel.
     */
    public function testDeleteGoesOnWhenAFileCannotBeRemoved(): void
    {
        if (\function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            $this->markTestSkipped('root ignore les droits des dossiers : chmod 0555 n\'empêche pas la suppression.');
        }
        $photo = $this->addPhoto($this->album);
        $lockedDir = \dirname(static::getContainer()->get(PhotoStorage::class)->originalPath($photo));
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
        // Deux requêtes sur le même noyau : le journal remplacé sert aussi à la seconde.
        $this->client->disableReboot();
        $this->logIn($this->client);
        static::getContainer()->set('logger', $logger);
        $this->client->request('GET', '/photos/'.$photo->getId());

        chmod($lockedDir, 0o555);
        try {
            $this->client->submitForm('Supprimer cette photo');
        } finally {
            chmod($lockedDir, 0o775);
        }

        $this->assertResponseRedirects('/albums/bord-de-mer', 303);
        $this->assertSame(0, $this->countPhotos());
        $warnings = preg_grep('/^warning .*'.$photo->getId().'/', $logger->lines);
        $this->assertCount(1, $warnings ?: [], implode("\n", $logger->lines));
    }
}
