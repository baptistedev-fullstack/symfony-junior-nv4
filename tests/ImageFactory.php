<?php

namespace App\Tests;

/**
 * Fabrique les fichiers envoyés par les tests. Chaque méthode rend le chemin d'un fichier temporaire,
 * supprimé à la fin des tests.
 */
final class ImageFactory
{
    /** @var list<string> */
    private static array $files = [];

    public static function jpeg(int $width = 40, int $height = 30): string
    {
        return self::gd('jpg', $width, $height, static fn (\GdImage $image): bool => imagejpeg($image, null, 90));
    }

    public static function png(int $width = 40, int $height = 30): string
    {
        return self::gd('png', $width, $height, static fn (\GdImage $image): bool => imagepng($image, null, 9));
    }

    public static function webp(int $width = 40, int $height = 30): string
    {
        return self::gd('webp', $width, $height, static fn (\GdImage $image): bool => imagewebp($image, null, 90));
    }

    /**
     * Un script PHP qui se fait passer pour une photo.
     */
    public static function phpRenamed(): string
    {
        return self::file('jpg', "<?php echo 'pwned';\n");
    }

    /**
     * Un vrai JPEG, suivi de code PHP : il passe les contrôles du type et de la taille.
     */
    public static function polyglot(): string
    {
        return self::file('jpg', file_get_contents(self::jpeg())."<?php echo 'pwned'; __halt_compiler();");
    }

    /**
     * Un PNG en palette de 12000 × 12000 pixels (144 millions) qui ne pèse que quelques Ko.
     *
     * Écrit octet par octet et non par GD : GD devrait d'abord créer l'image entière en mémoire.
     */
    public static function huge(): string
    {
        $side = 12000;
        $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));

        // Une ligne : l'octet de filtre (0), puis 1 bit par pixel, tous à la couleur 0.
        $row = "\0".str_repeat("\0", intdiv($side + 7, 8));
        $deflate = deflate_init(\ZLIB_ENCODING_DEFLATE);
        $data = '';
        for ($y = 0; $y < $side; ++$y) {
            $data .= deflate_add($deflate, $row, \ZLIB_NO_FLUSH);
        }
        $data .= deflate_add($deflate, '', \ZLIB_FINISH);

        return self::file('png', "\x89PNG\r\n\x1a\n"
            .$chunk('IHDR', pack('NNCCCCC', $side, $side, 1, 3, 0, 0, 0))
            .$chunk('PLTE', "\x40\x80\xc0")
            .$chunk('IDAT', $data)
            .$chunk('IEND', ''));
    }

    public static function empty(string $extension = 'jpg'): string
    {
        return self::file($extension, '');
    }

    /**
     * Copie un fichier sous un autre nom, dans un dossier temporaire à lui.
     */
    public static function rename(string $path, string $name): string
    {
        $dir = sys_get_temp_dir().'/nv4-'.bin2hex(random_bytes(8));
        mkdir($dir);
        copy($path, $dir.'/'.$name);
        self::track($dir.'/'.$name);

        return $dir.'/'.$name;
    }

    /**
     * Couleur fixe d'après les dimensions : la même image donne toujours les mêmes octets.
     *
     * @param \Closure(\GdImage): bool $encode
     */
    private static function gd(string $extension, int $width, int $height, \Closure $encode): string
    {
        $image = imagecreatetruecolor($width, $height);
        $rgb = ($width * 7919 + $height * 104729) % 0xFFFFFF;
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocate($image, $rgb >> 16 & 0xFF, $rgb >> 8 & 0xFF, $rgb & 0xFF));
        // Une diagonale, pour que l'image ne soit pas unie.
        imageline($image, 0, 0, $width - 1, $height - 1, imagecolorallocate($image, 255, 255, 255));

        ob_start();
        $encode($image);

        return self::file($extension, (string) ob_get_clean());
    }

    private static function file(string $extension, string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'nv4-');
        unlink($path);
        $path .= '.'.$extension;
        file_put_contents($path, $bytes);
        self::track($path);

        return $path;
    }

    private static function track(string $path): void
    {
        if ([] === self::$files) {
            register_shutdown_function(static function (): void {
                foreach (self::$files as $file) {
                    @unlink($file);
                    if (str_starts_with(basename(\dirname($file)), 'nv4-')) {
                        @rmdir(\dirname($file));
                    }
                }
            });
        }
        self::$files[] = $path;
    }
}
