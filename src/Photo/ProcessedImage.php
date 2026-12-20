<?php

namespace App\Photo;

/**
 * Image ré-encodée par GD : elle ne contient plus que des pixels.
 */
final readonly class ProcessedImage
{
    public function __construct(
        public string $bytes,
        public ImageFormat $format,
        public int $width,
        public int $height,
    ) {
    }
}
