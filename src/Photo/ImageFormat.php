<?php

namespace App\Photo;

/**
 * Formats acceptés, désignés par leur type MIME.
 */
enum ImageFormat: string
{
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';
    case Webp = 'image/webp';

    /**
     * Extension du fichier gardé : elle vient du type détecté, jamais du nom envoyé.
     */
    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
        };
    }
}
