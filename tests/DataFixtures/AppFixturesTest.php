<?php

namespace App\Tests\DataFixtures;

use App\DataFixtures\AppFixtures;
use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Photo\Visibility;
use App\Tests\StorageTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AppFixturesTest extends KernelTestCase
{
    use StorageTrait;

    protected function setUp(): void
    {
        $this->resetStorage();
    }

    public function testFixturesLoad(): void
    {
        $container = static::getContainer();
        $entityManager = $container->get(EntityManagerInterface::class);
        $storage = $container->get(PhotoStorage::class);

        $container->get(AppFixtures::class)->load($entityManager);

        $albums = $entityManager->getRepository(Album::class)->findAll();
        $visibilities = array_map(static fn (Album $album): Visibility => $album->getVisibility(), $albums);
        $this->assertCount(3, $albums);
        $this->assertSame(2, \count(array_keys($visibilities, Visibility::Public, true)));
        $this->assertSame(1, \count(array_keys($visibilities, Visibility::Private, true)));

        $photos = $entityManager->getRepository(Photo::class)->findAll();
        $this->assertCount(9, $photos);
        foreach ($albums as $album) {
            $this->assertCount(3, array_filter($photos, static fn (Photo $photo): bool => $photo->getAlbum() === $album));
        }
        foreach ($photos as $photo) {
            $this->assertFileExists($storage->originalPath($photo));
            foreach (ThumbnailSize::cases() as $size) {
                $this->assertFileExists($storage->thumbnailPath($photo, $size));
            }
        }
        $this->assertCount(27, $this->storedFiles());
    }
}
