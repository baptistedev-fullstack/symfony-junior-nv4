<?php

namespace App\Tests\Command;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\PhotoImporter;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Tests\ImageFactory;
use App\Tests\StorageTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Tester\CommandTester;

final class RegenerateThumbnailsCommandTest extends KernelTestCase
{
    use StorageTrait;

    private const int LONG_AGO = 1_000_000_000;

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testRegeneratesOnlyTheAskedSizes(): void
    {
        $photo = $this->importPhoto('bord-de-mer');
        $storage = static::getContainer()->get(PhotoStorage::class);
        $small = $storage->thumbnailPath($photo, ThumbnailSize::Small);
        $large = $storage->thumbnailPath($photo, ThumbnailSize::Large);
        touch($small, self::LONG_AGO);
        touch($large, self::LONG_AGO);

        $tester = $this->tester();
        $tester->execute(['--size' => ['small']]);
        clearstatcache();

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertGreaterThan(self::LONG_AGO, filemtime($small));
        $this->assertSame(self::LONG_AGO, filemtime($large));
        $this->assertSame('image/webp', mime_content_type($small));
    }

    public function testWithoutOptionEverySizeIsRegenerated(): void
    {
        $photo = $this->importPhoto('bord-de-mer');
        $storage = static::getContainer()->get(PhotoStorage::class);
        $paths = array_map(static fn (ThumbnailSize $size): string => $storage->thumbnailPath($photo, $size), ThumbnailSize::cases());
        foreach ($paths as $path) {
            unlink($path);
        }

        $tester = $this->tester();
        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
        foreach ($paths as $path) {
            $this->assertFileExists($path);
        }
    }

    public function testAlbumOptionLimitsThePhotos(): void
    {
        $inside = $this->importPhoto('bord-de-mer');
        $outside = $this->importPhoto('montagne', 41);
        $storage = static::getContainer()->get(PhotoStorage::class);
        $insidePath = $storage->thumbnailPath($inside, ThumbnailSize::Small);
        $outsidePath = $storage->thumbnailPath($outside, ThumbnailSize::Small);
        touch($insidePath, self::LONG_AGO);
        touch($outsidePath, self::LONG_AGO);

        $tester = $this->tester();
        $tester->execute(['--album' => 'bord-de-mer']);
        clearstatcache();

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertGreaterThan(self::LONG_AGO, filemtime($insidePath));
        $this->assertSame(self::LONG_AGO, filemtime($outsidePath));
    }

    public function testUnknownAlbumIsRefused(): void
    {
        $tester = $this->tester();
        $tester->execute(['--album' => 'absent']);

        $this->assertSame(2, $tester->getStatusCode());
        $this->assertStringContainsString('absent', $tester->getDisplay());
    }

    public function testMissingOriginalIsReportedAndOthersContinue(): void
    {
        $broken = $this->importPhoto('bord-de-mer');
        $fine = $this->importPhoto('montagne', 41);
        $storage = static::getContainer()->get(PhotoStorage::class);
        unlink($storage->originalPath($broken));
        $finePath = $storage->thumbnailPath($fine, ThumbnailSize::Small);
        touch($finePath, self::LONG_AGO);

        $tester = $this->tester();
        $tester->execute([]);
        clearstatcache();

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString($broken->getId()->toRfc4122(), $tester->getDisplay());
        $this->assertGreaterThan(self::LONG_AGO, filemtime($finePath));
    }

    public function testUnknownSizeIsRefused(): void
    {
        $this->expectException(InvalidOptionException::class);
        $this->expectExceptionMessage('Supported values are "small", "large".');

        $this->tester()->execute(['--size' => ['huge']]);
    }

    private function tester(): CommandTester
    {
        $application = new Application(static::bootKernel());

        return new CommandTester($application->find('app:thumbnails:regenerate'));
    }

    private function importPhoto(string $slug, int $width = 40): Photo
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $album = new Album($slug, $slug, Visibility::Public, new DatePoint('2027-01-04 10:00 UTC'));
        $entityManager->persist($album);
        $entityManager->flush();

        return static::getContainer()->get(PhotoImporter::class)->import($album, new \SplFileInfo(ImageFactory::jpeg($width, 30)));
    }
}
