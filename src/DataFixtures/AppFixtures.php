<?php

namespace App\DataFixtures;

use App\Entity\Album;
use App\Photo\PhotoImporter;
use App\Photo\Visibility;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\Clock\DatePoint;

/**
 * Trois albums de trois photos, toujours les mêmes : des aplats de couleurs fixes, dessinés par GD.
 */
class AppFixtures extends Fixture
{
    /**
     * Titre, slug, visibilité, date de création (UTC), puis légende et couleurs (fond, bande) de chaque photo.
     */
    private const array ALBUMS = [
        ['Bord de mer', 'bord-de-mer', Visibility::Public, '2027-01-04 10:00', [
            ['Le phare', 0x1E6091, 0xF4D35E],
            [null, 0x168AAD, 0xFFFFFF],
            ['Marée basse', 0xD9C5A0, 0x34A0A4],
        ]],
        ['Montagne', 'montagne', Visibility::Public, '2027-01-05 10:00', [
            ['Le refuge', 0x2D6A4F, 0xFFFFFF],
            [null, 0x6C757D, 0xADB5BD],
            ['Lac d\'altitude', 0x1B4965, 0x95D5B2],
        ]],
        ['Famille', 'famille', Visibility::Private, '2027-01-06 10:00', [
            ['Anniversaire', 0xE63946, 0xF1FAEE],
            [null, 0xF4A261, 0x264653],
            ['Le jardin', 0x588157, 0xDDA15E],
        ]],
    ];

    public function __construct(private readonly PhotoImporter $importer)
    {
    }

    public function load(ObjectManager $manager): void
    {
        foreach (self::ALBUMS as [$title, $slug, $visibility, $createdAt, $photos]) {
            $album = new Album($title, $slug, $visibility, new DatePoint($createdAt.' UTC'));
            $manager->persist($album);
            $manager->flush();

            foreach ($photos as [$caption, $background, $stripe]) {
                $path = $this->drawImage($background, $stripe);
                try {
                    $this->importer->import($album, new \SplFileInfo($path), $caption);
                } finally {
                    unlink($path);
                }
            }
        }
    }

    /**
     * Un JPEG de 1200 × 800 : un fond et une bande horizontale.
     */
    private function drawImage(int $background, int $stripe): string
    {
        $image = imagecreatetruecolor(1200, 800);
        imagefilledrectangle($image, 0, 0, 1199, 799, $this->color($image, $background));
        imagefilledrectangle($image, 0, 500, 1199, 620, $this->color($image, $stripe));

        // tempnam() crée un fichier vide sans extension : on le remplace par le même nom suivi de .jpg.
        $temporary = tempnam(sys_get_temp_dir(), 'fixture-');
        unlink($temporary);
        $path = $temporary.'.jpg';
        imagejpeg($image, $path, 90);

        return $path;
    }

    private function color(\GdImage $image, int $rgb): int
    {
        $color = imagecolorallocate($image, $rgb >> 16 & 0xFF, $rgb >> 8 & 0xFF, $rgb & 0xFF);

        return false !== $color ? $color : throw new \RuntimeException('GD n\'a pas pu créer la couleur.');
    }
}
