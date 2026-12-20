<?php

namespace App\Tests\Photo;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\OrphanFinder;
use App\Photo\PhotoImporter;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Tests\ImageFactory;
use App\Tests\StorageTrait;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;

final class OrphanFinderTest extends KernelTestCase
{
    use StorageTrait;

    private const string NOW = '2027-01-04 12:00:00 UTC';

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testFileWithoutRowOlderThanAnHourIsAnOrphan(): void
    {
        $orphan = $this->orphanOriginal('-2 hours');

        $this->assertSame([$orphan], $this->found());
    }

    public function testOrphanThumbnailsAndTemporaryFilesAreFound(): void
    {
        $thumbnail = $this->orphanThumbnail('-2 hours');
        $temporary = $this->temporaryFile('-2 hours');

        $this->assertEqualsCanonicalizing([$thumbnail, $temporary], $this->found());
    }

    public function testRecentFileIsKept(): void
    {
        $this->orphanOriginal('-59 minutes');
        $this->temporaryFile('-59 minutes');

        $this->assertSame([], $this->found());
    }

    public function testFileExactlyAtTheLimitIsKept(): void
    {
        $this->orphanOriginal('-1 hour');

        $this->assertSame([], $this->found());
    }

    public function testFilesOfExistingPhotosAreNeverOrphans(): void
    {
        $photo = $this->importPhoto();
        $storage = static::getContainer()->get(PhotoStorage::class);
        $paths = [$storage->originalPath($photo)];
        foreach (ThumbnailSize::cases() as $size) {
            $paths[] = $storage->thumbnailPath($photo, $size);
        }
        foreach ($paths as $path) {
            touch($path, new DatePoint(self::NOW)->modify('-1 week')->getTimestamp());
        }
        $orphan = $this->orphanOriginal('-2 hours');

        $this->assertSame([$orphan], $this->found());
    }

    public function testUnknownFilesAreLeftAlone(): void
    {
        $dir = $this->storageDir().'/originals/zz';
        mkdir($dir, 0o775, true);
        file_put_contents($dir.'/notes.txt', 'à moi');
        touch($dir.'/notes.txt', new DatePoint(self::NOW)->modify('-1 week')->getTimestamp());

        $this->assertSame([], $this->found());
    }

    public function testNothingIsFoundWithoutStorage(): void
    {
        $this->assertSame([], $this->found());
    }

    public function testFileVanishingDuringTheScanIsIgnored(): void
    {
        $orphan = $this->orphanOriginal('-2 hours');
        $vanishing = new class(\sprintf('%s/originals/ab/%s.jpg', $this->storageDir(), Uuid::v7()->toRfc4122())) extends \SplFileInfo {
            public function isFile(): bool
            {
                return true;
            }
        };
        $real = static::getContainer()->get(PhotoStorage::class);
        $storage = new class($this->storageDir(), $vanishing, $real) extends PhotoStorage {
            public function __construct(string $dir, private readonly \SplFileInfo $vanishing, private readonly PhotoStorage $real)
            {
                parent::__construct($dir);
            }

            public function files(): iterable
            {
                yield $this->vanishing;
                yield from $this->real->files();
            }
        };
        $finder = new OrphanFinder($storage, static::getContainer()->get(Connection::class));

        $paths = array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), [...$finder->find(new DatePoint(self::NOW)->modify('-1 hour'))]);

        $this->assertSame([$orphan], $paths);
    }

    /**
     * @return list<string>
     */
    private function found(): array
    {
        $finder = static::getContainer()->get(OrphanFinder::class);
        $paths = [];
        foreach ($finder->find(new DatePoint(self::NOW)->modify('-1 hour')) as $file) {
            $paths[] = $file->getPathname();
        }
        sort($paths);

        return $paths;
    }

    private function orphanOriginal(string $age): string
    {
        $id = Uuid::v7()->toRfc4122();

        return $this->plant(\sprintf('originals/%s/%s.jpg', substr($id, -2), $id), $age);
    }

    private function orphanThumbnail(string $age): string
    {
        return $this->plant(\sprintf('thumbnails/small/%s.webp', Uuid::v7()->toRfc4122()), $age);
    }

    private function temporaryFile(string $age): string
    {
        return $this->plant('originals/ab/.tmp-'.bin2hex(random_bytes(3)), $age);
    }

    private function plant(string $relative, string $age): string
    {
        $path = $this->storageDir().'/'.$relative;
        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0o775, true);
        }
        file_put_contents($path, 'x');
        touch($path, new DatePoint(self::NOW)->modify($age)->getTimestamp());

        return $path;
    }

    private function importPhoto(): Photo
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $album = new Album('Bord de mer', 'bord-de-mer', Visibility::Public, new DatePoint(self::NOW));
        $entityManager->persist($album);
        $entityManager->flush();

        return static::getContainer()->get(PhotoImporter::class)->import($album, new \SplFileInfo(ImageFactory::jpeg()));
    }
}
