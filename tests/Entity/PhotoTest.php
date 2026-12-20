<?php

namespace App\Tests\Entity;

use App\Entity\Album;
use App\Entity\Photo;
use App\Photo\ImageFormat;
use App\Photo\Visibility;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\UuidV7;

final class PhotoTest extends TestCase
{
    public function testAltTextIsTheCaptionOrDescribesThePhoto(): void
    {
        $now = new DatePoint('2027-01-04 10:00 UTC');
        $album = new Album('Bord de mer', 'bord-de-mer', Visibility::Public, $now);

        $withCaption = new Photo($album, ImageFormat::Jpeg, 40, 30, 120, str_repeat('a', 64), $now, 'Le phare');
        $withoutCaption = new Photo($album, ImageFormat::Jpeg, 40, 30, 120, str_repeat('b', 64), $now);

        $this->assertSame('Le phare', $withCaption->altText(1));
        $this->assertSame('Photo 2 de l\'album Bord de mer', $withoutCaption->altText(2));
    }

    public function testIdIsAUuidV7CreatedByTheApplication(): void
    {
        $now = new DatePoint('2027-01-04 10:00 UTC');
        $album = new Album('Bord de mer', 'bord-de-mer', Visibility::Public, $now);

        $photo = new Photo($album, ImageFormat::Jpeg, 40, 30, 120, str_repeat('a', 64), $now);

        // Connu avant l'enregistrement : il sert de nom au fichier écrit avant flush().
        $this->assertInstanceOf(UuidV7::class, $photo->getId());
    }
}
