<?php

namespace App\Photo;

enum ThumbnailSize: string
{
    case Small = 'small';
    case Large = 'large';

    /**
     * Plus grand côté de la miniature, en pixels.
     */
    public function maxSide(): int
    {
        return match ($this) {
            self::Small => 400,
            self::Large => 1600,
        };
    }

    /**
     * Dimensions de la miniature d'une image : plus grand côté réduit à maxSide(), jamais agrandi.
     *
     * @return array{positive-int, positive-int} largeur et hauteur, en pixels
     */
    public function fit(int $width, int $height): array
    {
        $scale = min(1, $this->maxSide() / max($width, $height));

        return [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
    }
}
