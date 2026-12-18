<?php

namespace App\Photo;

/**
 * Décode une image avec GD et la ré-encode : le fichier produit ne contient plus que des pixels,
 * sans métadonnées (EXIF, position GPS) ni données cachées après l'image.
 */
class ImageProcessor
{
    private const int JPEG_QUALITY = 85;
    private const int PNG_COMPRESSION = 6;
    private const int WEBP_QUALITY = 82;
    private const string UNREADABLE = 'Ce fichier est vide ou abîmé.';

    /**
     * @throws PhotoRejected si GD ne lit pas le fichier
     */
    public function process(string $path): ProcessedImage
    {
        $format = $this->detect($path);
        $image = $this->decode($path, $format);
        if (ImageFormat::Jpeg === $format) {
            // Les téléphones enregistrent la photo telle que le capteur la voit, et l'angle dans l'EXIF.
            // Le ré-encodage efface l'EXIF : on applique donc la rotation aux pixels.
            $image = $this->orient($image, $this->orientation($path));
        }

        return new ProcessedImage($this->encode($image, $format), $format, imagesx($image), imagesy($image));
    }

    /**
     * Rend les octets d'une miniature WebP : plus grand côté réduit à $size->maxSide(), jamais agrandi.
     */
    public function thumbnail(string $originalPath, ThumbnailSize $size): string
    {
        $image = $this->decode($originalPath, $this->detect($originalPath));
        $width = imagesx($image);
        $height = imagesy($image);
        [$thumbnailWidth, $thumbnailHeight] = $size->fit($width, $height);

        if ([$thumbnailWidth, $thumbnailHeight] !== [$width, $height]) {
            $thumbnail = imagecreatetruecolor($thumbnailWidth, $thumbnailHeight);
            // Garde la transparence d'un PNG ou d'un WebP.
            imagealphablending($thumbnail, false);
            imagecopyresampled($thumbnail, $image, 0, 0, 0, 0, imagesx($thumbnail), imagesy($thumbnail), $width, $height);
            $image = $thumbnail;
        }

        return $this->encode($image, ImageFormat::Webp);
    }

    /**
     * Le type vient des premiers octets du fichier, jamais de son nom.
     */
    private function detect(string $path): ImageFormat
    {
        $info = $this->quietly(static fn (): array|false => getimagesize($path));

        return match (\is_array($info) ? $info[2] : null) {
            \IMAGETYPE_JPEG => ImageFormat::Jpeg,
            \IMAGETYPE_PNG => ImageFormat::Png,
            \IMAGETYPE_WEBP => ImageFormat::Webp,
            default => throw new PhotoRejected(self::UNREADABLE),
        };
    }

    /**
     * Un PNG ou un WebP tronqué ne se décode pas du tout : seul le résultat compte. Un avertissement de libpng
     * (profil de couleur ICC mal formé, par exemple) n'empêche pas de garder les pixels.
     */
    private function decode(string $path, ImageFormat $format): \GdImage
    {
        $image = match ($format) {
            ImageFormat::Jpeg => $this->decodeJpeg($path),
            ImageFormat::Png => $this->quietly(static fn (): \GdImage|false => imagecreatefrompng($path)),
            ImageFormat::Webp => $this->quietly(static fn (): \GdImage|false => imagecreatefromwebp($path)),
        };

        if (!$image instanceof \GdImage) {
            throw new PhotoRejected(self::UNREADABLE);
        }

        return $image;
    }

    /**
     * Refuse un JPEG tronqué, et lui seul. Par défaut, GD complète en gris un JPEG tronqué sans rien dire :
     * on lui demande donc de signaler les défauts (gd.jpeg_ignore_warning=0).
     *
     * Les autres défauts que libjpeg corrige, comme des octets en trop entre deux segments (photos de certains
     * appareils ou logiciels), ne sont pas un refus. Le GD du système décode l'image et avertit. Le GD fourni
     * avec PHP (celui de l'image Docker) abandonne au premier défaut signalé : on relit alors l'image en
     * ignorant les défauts.
     */
    private function decodeJpeg(string $path): \GdImage|false
    {
        $previous = ini_get('gd.jpeg_ignore_warning');
        $warnings = [];

        try {
            ini_set('gd.jpeg_ignore_warning', '0');
            $image = $this->quietly(static fn (): \GdImage|false => imagecreatefromjpeg($path), $warnings);

            foreach ($warnings as $warning) {
                // Le texte de libjpeg (JWRN_JPEG_EOF), le même dans libjpeg-turbo.
                if (str_contains($warning, 'Premature end of JPEG file')) {
                    return false;
                }
            }

            if (!$image instanceof \GdImage) {
                ini_set('gd.jpeg_ignore_warning', '1');
                $image = $this->quietly(static fn (): \GdImage|false => imagecreatefromjpeg($path));
            }

            return $image;
        } finally {
            if (false !== $previous) {
                ini_set('gd.jpeg_ignore_warning', $previous);
            }
        }
    }

    /**
     * Valeur EXIF Orientation, de 1 (rien à faire) à 8. Un EXIF illisible n'est pas un refus : on garde l'image telle quelle.
     */
    private function orientation(string $path): int
    {
        $exif = $this->quietly(static fn (): array|false => exif_read_data($path));
        $orientation = \is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return \is_int($orientation) ? $orientation : 1;
    }

    private function orient(\GdImage $image, int $orientation): \GdImage
    {
        // imagerotate() tourne dans le sens inverse des aiguilles d'une montre.
        return match ($orientation) {
            2 => $this->flip($image, \IMG_FLIP_HORIZONTAL),
            3 => $this->rotate($image, 180),
            4 => $this->flip($image, \IMG_FLIP_VERTICAL),
            5 => $this->flip($this->rotate($image, -90), \IMG_FLIP_HORIZONTAL),
            6 => $this->rotate($image, -90),
            7 => $this->flip($this->rotate($image, 90), \IMG_FLIP_HORIZONTAL),
            8 => $this->rotate($image, 90),
            default => $image,
        };
    }

    private function rotate(\GdImage $image, int $angle): \GdImage
    {
        return imagerotate($image, $angle, 0) ?: throw new \RuntimeException('GD n\'a pas pu tourner l\'image.');
    }

    private function flip(\GdImage $image, int $mode): \GdImage
    {
        imageflip($image, $mode);

        return $image;
    }

    private function encode(\GdImage $image, ImageFormat $format): string
    {
        if (ImageFormat::Webp === $format) {
            // L'encodeur WebP refuse les images en palette.
            imagepalettetotruecolor($image);
        }
        imagesavealpha($image, true);

        ob_start();
        try {
            $encoded = match ($format) {
                ImageFormat::Jpeg => imagejpeg($image, null, self::JPEG_QUALITY),
                ImageFormat::Png => imagepng($image, null, self::PNG_COMPRESSION),
                ImageFormat::Webp => imagewebp($image, null, self::WEBP_QUALITY),
            };
        } finally {
            $bytes = ob_get_clean();
        }

        if (!$encoded || !\is_string($bytes) || '' === $bytes) {
            throw new \RuntimeException('GD n\'a pas pu encoder l\'image.');
        }

        return $bytes;
    }

    /**
     * Lance $operation en notant ses avertissements au lieu de les afficher : GD et EXIF en émettent pour un fichier abîmé.
     *
     * @template T
     *
     * @param \Closure(): T $operation
     * @param list<string>  $warnings
     *
     * @return T
     */
    private function quietly(\Closure $operation, array &$warnings = []): mixed
    {
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
