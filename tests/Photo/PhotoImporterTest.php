<?php

namespace App\Tests\Photo;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\ImageFormat;
use App\Photo\ImageProcessor;
use App\Photo\PhotoImporter;
use App\Photo\PhotoRejected;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Repository\PhotoRepository;
use App\Tests\ImageFactory;
use App\Tests\StorageTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Console\Input\File\InputFile;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class PhotoImporterTest extends KernelTestCase
{
    use StorageTrait;

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testImportStoresAReencodedFileAndAThumbnailPerSize(): void
    {
        // Un vrai JPEG suivi de code PHP : il passe les contrôles, seul le ré-encodage le nettoie.
        $path = ImageFactory::polyglot();
        $storage = static::getContainer()->get(PhotoStorage::class);

        $photo = $this->importer()->import($this->album(), new UploadedFile($path, 'photo.jpg', test: true), 'Le phare');

        $original = $storage->originalPath($photo);
        $this->assertFileExists($original);
        $this->assertNotSame(file_get_contents($path), file_get_contents($original));
        $this->assertSame(ImageFormat::Jpeg, $photo->getFormat());
        $this->assertSame([40, 30], [$photo->getWidth(), $photo->getHeight()]);
        $this->assertSame(filesize($original), $photo->getSize());
        $this->assertSame(hash_file('sha256', $original), $photo->getSha256());
        foreach (ThumbnailSize::cases() as $size) {
            $this->assertSame('image/webp', mime_content_type($storage->thumbnailPath($photo, $size)));
        }
        $this->assertCount(3, $this->storedFiles());
        $this->assertStorageHasNoPhp();

        $saved = $this->findPhoto($photo);
        $this->assertSame('Le phare', $saved->getCaption());
        $this->assertSame($photo->getSha256(), $saved->getSha256());
    }

    /**
     * @param \Closure(): string $file
     */
    #[DataProvider('lyingFiles')]
    public function testLyingFilesAreRejected(\Closure $file, string $message): void
    {
        $album = $this->album();

        try {
            $this->importer()->import($album, InputFile::fromPath($file()));
            $this->fail('Le fichier aurait dû être refusé.');
        } catch (PhotoRejected $exception) {
            $this->assertSame($message, $exception->getMessage());
        }

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(0, static::getContainer()->get(PhotoRepository::class)->count());
    }

    /**
     * @return iterable<string, array{\Closure(): string, string}>
     */
    public static function lyingFiles(): iterable
    {
        yield 'PHP renommé en .jpg' => [static fn (): string => ImageFactory::phpRenamed(), 'Ce fichier n\'est pas une image JPEG, PNG ou WebP.'];
        yield 'PNG nommé .jpg' => [static fn (): string => ImageFactory::rename(ImageFactory::png(), 'photo.jpg'), 'Ce fichier n\'est pas une image JPEG, PNG ou WebP.'];
        yield 'texte nommé .txt' => [static fn (): string => ImageFactory::rename(ImageFactory::phpRenamed(), 'notes.txt'), 'Ce fichier n\'est pas une image JPEG, PNG ou WebP.'];
        yield 'JPEG tronqué' => [static fn (): string => self::truncatedJpeg(), 'Ce fichier est vide ou abîmé.'];
        yield 'fichier vide' => [static fn (): string => ImageFactory::empty(), 'Ce fichier est vide ou abîmé.'];
        yield '144 millions de pixels' => [static fn (): string => ImageFactory::huge(), 'Cette image est trop grande : 40 millions de pixels au plus.'];
    }

    public function testHugeImageIsRejectedBeforeDecoding(): void
    {
        $processor = $this->createMock(ImageProcessor::class);
        $processor->expects($this->never())->method('process');

        $this->expectException(PhotoRejected::class);

        $this->importer(processor: $processor)->import($this->album(), InputFile::fromPath(ImageFactory::huge()));
    }

    public function testSamePhotoTwiceInOneAlbumIsRejected(): void
    {
        $path = ImageFactory::png();
        $album = $this->album();
        $importer = $this->importer();
        $importer->import($album, InputFile::fromPath($path));
        // Dans un autre album, la même photo est acceptée.
        $importer->import($this->album('Autre album', 'autre-album'), InputFile::fromPath($path));

        try {
            $importer->import($album, InputFile::fromPath($path));
            $this->fail('Le doublon aurait dû être refusé.');
        } catch (PhotoRejected $exception) {
            $this->assertSame('Cette photo est déjà dans l\'album.', $exception->getMessage());
        }

        $this->assertSame(2, static::getContainer()->get(PhotoRepository::class)->count());
        $this->assertCount(6, $this->storedFiles());
    }

    public function testFailedFlushRemovesTheWrittenFiles(): void
    {
        $failure = new \RuntimeException('La base ne répond plus.');
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('flush')->willThrowException($failure);

        try {
            $this->importer(entityManager: $entityManager)->import($this->album(), InputFile::fromPath(ImageFactory::jpeg()));
            $this->fail('L\'échec de flush() aurait dû remonter.');
        } catch (\RuntimeException $exception) {
            $this->assertSame($failure, $exception);
        }

        $this->assertSame([], $this->storedFiles());
    }

    public function testFailedCleanupDoesNotHideTheFlushError(): void
    {
        if (\function_exists('posix_geteuid') && 0 === posix_geteuid()) {
            $this->markTestSkipped('root ignore les droits des dossiers : chmod 0555 n\'empêche pas la suppression.');
        }
        $failure = new \RuntimeException('La base ne répond plus.');
        $storage = static::getContainer()->get(PhotoStorage::class);
        $lockedDir = null;
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(static function (Photo $photo) use ($storage, &$lockedDir): void {
            // Dossier de l'original en lecture seule : unlink() y échouera.
            $lockedDir = \dirname($storage->originalPath($photo));
            chmod($lockedDir, 0o555);
        });
        $entityManager->method('flush')->willThrowException($failure);

        try {
            $this->importer(entityManager: $entityManager)->import($this->album(), InputFile::fromPath(ImageFactory::jpeg()));
            $this->fail('L\'échec de flush() aurait dû remonter.');
        } catch (\RuntimeException $exception) {
            $this->assertSame($failure, $exception);
        } finally {
            if (null !== $lockedDir) {
                chmod($lockedDir, 0o775);
            }
        }

        $this->assertNotNull($lockedDir);
    }

    public function testOriginalNameIsKeptNowhere(): void
    {
        $path = ImageFactory::rename(ImageFactory::jpeg(), 'secret-nom.jpg');

        $photo = $this->importer()->import($this->album(), new UploadedFile($path, 'secret-nom.jpg', test: true));

        $connection = static::getContainer()->get(Connection::class);
        $rows = json_encode([
            $connection->fetchAllAssociative('SELECT * FROM photo'),
            $connection->fetchAllAssociative('SELECT * FROM album'),
        ], \JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('secret-nom', $rows);
        $this->assertStringContainsString($photo->getSha256(), $rows);
        foreach ($this->storedFiles() as $file) {
            $this->assertStringNotContainsString('secret-nom', $file);
            $this->assertStringNotContainsString('secret-nom', (string) file_get_contents($file));
        }
        $this->assertCount(3, $this->storedFiles());
    }

    private static function truncatedJpeg(): string
    {
        $bytes = (string) file_get_contents(ImageFactory::jpeg(400, 300));
        $path = ImageFactory::rename(ImageFactory::empty(), 'tronque.jpg');
        file_put_contents($path, substr($bytes, 0, (int) (\strlen($bytes) * 0.7)));

        return $path;
    }

    private function importer(?ImageProcessor $processor = null, ?EntityManagerInterface $entityManager = null): PhotoImporter
    {
        $container = static::getContainer();
        if (null === $processor && null === $entityManager) {
            return $container->get(PhotoImporter::class);
        }

        return new PhotoImporter(
            $container->get(ValidatorInterface::class),
            $processor ?? $container->get(ImageProcessor::class),
            $container->get(PhotoStorage::class),
            $entityManager ?? $container->get(EntityManagerInterface::class),
            $container->get(PhotoRepository::class),
            $container->get(ClockInterface::class),
        );
    }

    private function album(string $title = 'Bord de mer', string $slug = 'bord-de-mer'): Album
    {
        $album = new Album($title, $slug, Visibility::Public, new DatePoint('2027-01-04 10:00 UTC'));
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist($album);
        $entityManager->flush();

        return $album;
    }

    /**
     * Relit la base : sans clear(), Doctrine rendrait l'objet déjà en mémoire.
     */
    private function findPhoto(Photo $photo): Photo
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $saved = $entityManager->find(Photo::class, $photo->getId());
        $this->assertInstanceOf(Photo::class, $saved);

        return $saved;
    }
}
