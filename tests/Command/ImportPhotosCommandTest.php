<?php

namespace App\Tests\Command;

use App\Command\ImportPhotosCommand;
use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\ImageFormat;
use App\Photo\PhotoImporter;
use App\Photo\Visibility;
use App\Repository\AlbumRepository;
use App\Tests\ImageFactory;
use App\Tests\StorageTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Exception\InvalidFileException;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportPhotosCommandTest extends KernelTestCase
{
    use StorageTrait;

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testImportsSeveralFiles(): void
    {
        $this->createAlbum('bord-de-mer');

        $tester = $this->tester();
        $tester->execute(['album' => 'bord-de-mer', 'files' => [ImageFactory::jpeg(40, 30), ImageFactory::png(41, 30)]]);

        $this->assertSame(0, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString('[OK] 1/2', $display);
        $this->assertStringContainsString('[OK] 2/2', $display);
        $this->assertSame(2, $this->countPhotos());
        // Un original et deux miniatures par photo.
        $this->assertCount(6, $this->storedFiles());
        $this->assertStorageHasNoPhp();
    }

    public function testLyingFileFailsTheCommandButOthersAreKept(): void
    {
        $this->createAlbum('bord-de-mer');

        $tester = $this->tester();
        $tester->execute(['album' => 'bord-de-mer', 'files' => [ImageFactory::jpeg(40, 30), ImageFactory::phpRenamed(), ImageFactory::jpeg(42, 30)]]);

        $this->assertSame(1, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString('[OK] 1/3', $display);
        $this->assertStringContainsString('[REFUSÉ] 2/3 : Ce fichier n\'est pas une image JPEG, PNG ou WebP.', $display);
        $this->assertStringContainsString('[OK] 3/3', $display);
        $this->assertSame(2, $this->countPhotos());
        $this->assertStorageHasNoPhp();
    }

    public function testSameFileTwiceInOneCommandIsRefusedWithoutBreakingTheRest(): void
    {
        $this->createAlbum('bord-de-mer');
        $path = ImageFactory::jpeg(40, 30);

        $tester = $this->tester();
        $tester->execute(['album' => 'bord-de-mer', 'files' => [$path, $path, ImageFactory::jpeg(43, 30)]]);

        $this->assertSame(1, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString('[OK] 1/3', $display);
        $this->assertStringContainsString('[REFUSÉ] 2/3 : Cette photo est déjà dans l\'album.', $display);
        $this->assertStringContainsString('[OK] 3/3', $display);
        $this->assertSame(2, $this->countPhotos());
    }

    public function testTwoIdenticalFilesAreRefusedTheSecondTime(): void
    {
        $this->createAlbum('bord-de-mer');
        $path = ImageFactory::jpeg(40, 30);

        $tester = $this->tester();
        $tester->execute(['album' => 'bord-de-mer', 'files' => [$path, $path]]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('[REFUSÉ] 2/2 : Cette photo est déjà dans l\'album.', $tester->getDisplay());
        $this->assertSame(1, $this->countPhotos());
        $this->assertCount(3, $this->storedFiles());
    }

    public function testMissingAlbumNeedsCreate(): void
    {
        $tester = $this->tester();
        $tester->execute(['album' => 'vacances', 'files' => [ImageFactory::jpeg()]]);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertStringContainsString('--create', $tester->getDisplay());
        $this->assertSame(0, $this->countPhotos());
        $this->assertSame(0, $this->countAlbums());

        $tester = $this->tester();
        $tester->execute(['album' => 'vacances', 'files' => [ImageFactory::jpeg()], '--create' => true, '--visibility' => 'private']);

        $this->assertSame(0, $tester->getStatusCode());
        $album = $this->entityManager()->getRepository(Album::class)->findOneBy(['slug' => 'vacances']);
        $this->assertInstanceOf(Album::class, $album);
        $this->assertSame(Visibility::Private, $album->getVisibility());
        $this->assertSame(1, $this->countPhotos());
    }

    public function testCreatedAlbumIsPublicByDefault(): void
    {
        $tester = $this->tester();
        $tester->execute(['album' => 'vacances', 'files' => [ImageFactory::jpeg()], '--create' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $album = $this->entityManager()->getRepository(Album::class)->findOneBy(['slug' => 'vacances']);
        $this->assertInstanceOf(Album::class, $album);
        $this->assertSame(Visibility::Public, $album->getVisibility());
    }

    public function testInvalidSlugIsNotCreated(): void
    {
        $tester = $this->tester();
        $tester->execute(['album' => 'Été !', 'files' => [ImageFactory::jpeg()], '--create' => true]);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertSame(0, $this->countAlbums());
    }

    public function testFailureWithAClosedEntityManagerStopsTheCommandClearly(): void
    {
        $album = new Album('Bord de mer', 'bord-de-mer', Visibility::Public, new DatePoint('2027-01-04 10:00 UTC'));
        $albums = $this->createStub(AlbumRepository::class);
        $albums->method('findOneBy')->willReturn($album);
        $importer = $this->createMock(PhotoImporter::class);
        $importer->expects($this->once())->method('import')->willThrowException(new \RuntimeException('Connexion perdue.'));
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('isOpen')->willReturn(false);

        $tester = new CommandTester(new ImportPhotosCommand($importer, $albums, $entityManager, new MockClock('2027-01-04 10:00:00 UTC')));
        $tester->execute(['album' => 'bord-de-mer', 'files' => [ImageFactory::jpeg(40, 30), ImageFactory::jpeg(41, 30), ImageFactory::jpeg(42, 30)]]);

        $this->assertSame(1, $tester->getStatusCode());
        $display = $tester->getDisplay();
        $this->assertStringContainsString('[ÉCHEC] 1/3 : Connexion perdue.', $display);
        $this->assertStringContainsString('les 2 fichiers suivants', $display);
        $this->assertStringNotContainsString('2/3', $display);
    }

    public function testFailureWithAnOpenEntityManagerKeepsGoing(): void
    {
        $album = new Album('Bord de mer', 'bord-de-mer', Visibility::Public, new DatePoint('2027-01-04 10:00 UTC'));
        $albums = $this->createStub(AlbumRepository::class);
        $albums->method('findOneBy')->willReturn($album);
        $importer = $this->createMock(PhotoImporter::class);
        $importer->expects($this->exactly(2))->method('import')->willReturnCallback(static function (Album $album, \SplFileInfo $file): Photo {
            static $calls = 0;
            if (1 === ++$calls) {
                throw new \RuntimeException('Disque plein.');
            }

            return new Photo($album, ImageFormat::Jpeg, 1, 1, 1, 'x', new DatePoint('2027-01-04 10:00 UTC'));
        });
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('isOpen')->willReturn(true);

        $tester = new CommandTester(new ImportPhotosCommand($importer, $albums, $entityManager, new MockClock('2027-01-04 10:00:00 UTC')));
        $tester->execute(['album' => 'bord-de-mer', 'files' => [ImageFactory::jpeg(40, 30), ImageFactory::jpeg(41, 30)]]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('[ÉCHEC] 1/2 : Disque plein.', $tester->getDisplay());
        $this->assertStringContainsString('[OK] 2/2', $tester->getDisplay());
    }

    public function testMissingPathIsExplained(): void
    {
        $this->createAlbum('bord-de-mer');

        // Console refuse le chemin avant d'appeler la commande, et son message nomme le fichier : rien n'est importé, pas même le premier.
        try {
            $this->tester()->execute(['album' => 'bord-de-mer', 'files' => [ImageFactory::jpeg(), '/chemin/qui/n/existe/pas.jpg']]);
            $this->fail('Le chemin absent aurait dû être refusé.');
        } catch (InvalidFileException $exception) {
            $this->assertStringContainsString('/chemin/qui/n/existe/pas.jpg', $exception->getMessage());
        }

        $this->assertSame(0, $this->countPhotos());
        $this->assertCount(0, $this->storedFiles());
    }

    public function testHelpListsVisibilities(): void
    {
        $application = new Application(static::bootKernel());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => 'help', 'command_name' => 'app:photos:import']);

        $this->assertStringContainsString('[possible values: public, private]', $tester->getDisplay());
    }

    private function tester(): CommandTester
    {
        $application = new Application(static::bootKernel());

        return new CommandTester($application->find('app:photos:import'));
    }

    private function createAlbum(string $slug): void
    {
        $entityManager = $this->entityManager();
        $entityManager->persist(new Album('Bord de mer', $slug, Visibility::Public, new DatePoint('2027-01-04 10:00 UTC')));
        $entityManager->flush();
    }

    private function countPhotos(): int
    {
        return $this->entityManager()->getRepository(Photo::class)->count([]);
    }

    private function countAlbums(): int
    {
        return $this->entityManager()->getRepository(Album::class)->count([]);
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
