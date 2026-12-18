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
}
