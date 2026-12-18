<?php

namespace App\Tests\Repository;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\ImageFormat;
use App\Photo\Visibility;
use App\Repository\PhotoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\DatePoint;

final class PhotoRepositoryTest extends KernelTestCase
{
    public function testDeletingAnAlbumDeletesItsPhotos(): void
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $now = new DatePoint('2027-01-04 10:00 UTC');
        $deleted = new Album('Vacances', 'vacances', Visibility::Public, $now);
        $kept = new Album('Famille', 'famille', Visibility::Private, $now);
        $entityManager->persist($deleted);
        $entityManager->persist($kept);
        foreach ([[$deleted, 'a'], [$deleted, 'b'], [$kept, 'a']] as [$album, $hash]) {
            $entityManager->persist(new Photo($album, ImageFormat::Jpeg, 40, 30, 120, str_repeat($hash, 64), $now));
        }
        $entityManager->flush();

        // La base supprime les photos (ON DELETE CASCADE) : Doctrine n'a pas à les charger.
        $entityManager->remove($deleted);
        $entityManager->flush();
        $entityManager->clear();

        $photos = static::getContainer()->get(PhotoRepository::class)->findAll();
        $this->assertCount(1, $photos);
        $this->assertSame('famille', $photos[0]->getAlbum()->getSlug());
    }
}
