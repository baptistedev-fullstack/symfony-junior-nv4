<?php

namespace App\Tests\Command;

use App\Command\CleanupStorageCommand;
use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\OrphanFinder;
use App\Photo\PhotoImporter;
use App\Photo\PhotoStorage;
use App\Photo\Visibility;
use App\Repository\PhotoRepository;
use App\Tests\ImageFactory;
use App\Tests\StorageTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Uid\Uuid;

final class CleanupStorageCommandTest extends KernelTestCase
{
    use StorageTrait;

    private const string NOW = '2027-01-04 12:00:00 UTC';

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testDeletesOldOrphansAndReportsTheCount(): void
    {
        $photo = $this->importPhoto();
        $photoFiles = $this->storedFiles();
        $old = $this->plant('-2 hours', 5);
        $recent = $this->plant('-59 minutes', 7);

        $tester = $this->tester();
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);
        $this->assertStringContainsString('1 fichier supprimé (5 octets)', $tester->getDisplay());
        $expected = [...$photoFiles, $recent];
        sort($expected);
        $this->assertSame($expected, $this->storedFiles());
        $this->assertNotNull($this->entityManager()->find(Photo::class, $photo->getId()));
    }

    public function testDryRunDeletesNothing(): void
    {
        $old = $this->plant('-2 hours', 5);

        $tester = $this->tester();
        $tester->execute(['--dry-run' => true]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileExists($old);
        $this->assertStringContainsString('1 fichier supprimable (5 octets)', $tester->getDisplay());
    }

    public function testNothingToCleanIsSaid(): void
    {
        $tester = $this->tester();
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('0 fichier supprimé (0 octet)', $tester->getDisplay());
    }

    public function testCleanupReportsMissingOriginalsWithoutDeletingRows(): void
    {
        $photo = $this->importPhoto();
        $storage = static::getContainer()->get(PhotoStorage::class);
        unlink($storage->originalPath($photo));

        $tester = $this->tester();
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString($photo->getId()->toRfc4122(), $tester->getDisplay());
        $this->assertStringContainsString('original manquant', $tester->getDisplay());
        $this->assertNotNull($this->entityManager()->find(Photo::class, $photo->getId()));
    }

    public function testFileVanishingBeforeItsSizeIsReadDoesNotStopTheCleanup(): void
    {
        $old = $this->plant('-2 hours', 5);
        $gone = new \SplFileInfo($this->storageDir().'/originals/ab/'.Uuid::v7()->toRfc4122().'.jpg');
        $container = static::getContainer();
        $finder = new class($container->get(PhotoStorage::class), $container->get(Connection::class), [$gone, new \SplFileInfo($old)]) extends OrphanFinder {
            /** @param list<\SplFileInfo> $files */
            public function __construct(PhotoStorage $storage, Connection $connection, private readonly array $files)
            {
                parent::__construct($storage, $connection);
            }

            public function find(DatePoint $olderThan): iterable
            {
                return $this->files;
            }
        };

        $tester = $this->tester($finder);
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertFileDoesNotExist($old);
        $this->assertStringContainsString('1 fichier supprimé (5 octets)', $tester->getDisplay());
    }

    public function testBlockedFileIsReportedAndFails(): void
    {
        if (0 === posix_geteuid()) {
            $this->markTestSkipped('En root, unlink() réussit malgré un dossier en lecture seule : le blocage ne peut pas être simulé.');
        }

        $old = $this->plant('-2 hours', 5);
        $dir = \dirname($old);
        chmod($dir, 0o555);

        try {
            $tester = $this->tester();
            $tester->execute([]);
        } finally {
            chmod($dir, 0o775);
        }

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('0 fichier supprimé', $tester->getDisplay());
        $this->assertStringContainsString('1 fichier n\'a pas pu être supprimé', $tester->getDisplay());
    }

    private function tester(?OrphanFinder $finder = null): CommandTester
    {
        static::bootKernel();
        $container = static::getContainer();
        $command = new CleanupStorageCommand(
            $finder ?? $container->get(OrphanFinder::class),
            $container->get(PhotoRepository::class),
            $container->get(PhotoStorage::class),
            $container->get(EntityManagerInterface::class),
            new MockClock(self::NOW),
        );

        return new CommandTester($command);
    }

    private function plant(string $age, int $bytes): string
    {
        $id = Uuid::v7()->toRfc4122();
        $path = \sprintf('%s/originals/%s/%s.jpg', $this->storageDir(), substr($id, -2), $id);
        mkdir(\dirname($path), 0o775, true);
        file_put_contents($path, str_repeat('x', $bytes));
        touch($path, new DatePoint(self::NOW)->modify($age)->getTimestamp());

        return $path;
    }

    private function importPhoto(): Photo
    {
        $entityManager = $this->entityManager();
        $album = new Album('Bord de mer', 'bord-de-mer', Visibility::Public, new DatePoint(self::NOW));
        $entityManager->persist($album);
        $entityManager->flush();
        $photo = static::getContainer()->get(PhotoImporter::class)->import($album, new \SplFileInfo(ImageFactory::jpeg()));
        // Les fichiers de la photo ont plus d'une heure : seule la ligne en base les protège.
        foreach ($this->storedFiles() as $file) {
            touch($file, new DatePoint(self::NOW)->modify('-1 week')->getTimestamp());
        }

        return $photo;
    }

    private function entityManager(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
