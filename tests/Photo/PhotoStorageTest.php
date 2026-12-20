<?php

namespace App\Tests\Photo;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\ImageFormat;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Tests\StorageTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

final class PhotoStorageTest extends KernelTestCase
{
    use StorageTrait;

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testPathsStayInsideTheStorageDir(): void
    {
        $photo = $this->photo();
        $id = $photo->getId()->toRfc4122();
        $storage = static::getContainer()->get(PhotoStorage::class);

        $this->assertSame($this->storageDir().'/originals/'.substr($id, -2).'/'.$id.'.png', $storage->originalPath($photo));
        $this->assertSame($this->storageDir().'/thumbnails/small/'.$id.'.webp', $storage->thumbnailPath($photo, ThumbnailSize::Small));
        $this->assertSame($this->storageDir().'/thumbnails/large/'.$id.'.webp', $storage->thumbnailPath($photo, ThumbnailSize::Large));
    }

    public function testWriteLeavesNoTemporaryFile(): void
    {
        $photo = $this->photo();
        $storage = static::getContainer()->get(PhotoStorage::class);

        $storage->write($storage->originalPath($photo), 'octets');

        $this->assertSame([$storage->originalPath($photo)], $this->storedFiles());
        $this->assertSame('octets', file_get_contents($storage->originalPath($photo)));
        $this->assertSame([$storage->originalPath($photo)], array_map(static fn (\SplFileInfo $file): string => $file->getPathname(), [...$storage->files()]));
    }

    public function testWrittenFileIsReadableByOtherUsers(): void
    {
        // tempnam() crée le fichier en 0600 : le serveur web ne pourrait pas lire ce qu'écrit la commande sous un autre compte.
        $photo = $this->photo();
        $storage = static::getContainer()->get(PhotoStorage::class);

        $storage->write($storage->originalPath($photo), 'octets');

        $this->assertSame(0o644, fileperms($storage->originalPath($photo)) & 0o777);
    }

    public function testDeleteIsQuietWhenFilesAreMissing(): void
    {
        $photo = $this->photo();
        $storage = static::getContainer()->get(PhotoStorage::class);
        // L'original seul : les miniatures manquent.
        $storage->write($storage->originalPath($photo), 'octets');

        $storage->delete($photo);
        $storage->delete($photo);

        $this->assertSame([], $this->storedFiles());
    }

    private function photo(): Photo
    {
        $album = new Album('Vacances', 'vacances', Visibility::Public, new DatePoint('2027-01-04 10:00 UTC'));

        return new Photo($album, ImageFormat::Png, 40, 30, 120, str_repeat('a', 64), new DatePoint('2027-01-04 10:00 UTC'));
    }
}
