<?php

namespace App\Tests\Photo;

use App\Photo\ImageFormat;
use App\Photo\ImageProcessor;
use App\Photo\PhotoRejected;
use App\Photo\ThumbnailSize;
use App\Tests\ImageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ImageProcessorTest extends TestCase
{
    #[DataProvider('formats')]
    public function testEachFormatIsReencodedInItsOwnFormat(string $factory, ImageFormat $format): void
    {
        $path = ImageFactory::$factory();

        $image = new ImageProcessor()->process($path);

        $this->assertSame($format, $image->format);
        $this->assertSame($format->value, new \finfo(\FILEINFO_MIME_TYPE)->buffer($image->bytes));
        $this->assertSame([40, 30], [$image->width, $image->height]);
        // Les fichiers de test sont encodés avec d'autres réglages : des octets identiques trahiraient une copie.
        $this->assertNotSame(file_get_contents($path), $image->bytes);
    }

    /**
     * @return iterable<string, array{string, ImageFormat}>
     */
    public static function formats(): iterable
    {
        yield 'JPEG' => ['jpeg', ImageFormat::Jpeg];
        yield 'PNG' => ['png', ImageFormat::Png];
        yield 'WebP' => ['webp', ImageFormat::Webp];
    }

    public function testPolyglotLosesItsCode(): void
    {
        $path = ImageFactory::polyglot();
        $this->assertStringContainsString('<?php', (string) file_get_contents($path));

        $image = new ImageProcessor()->process($path);

        $this->assertSame(ImageFormat::Jpeg, $image->format);
        $this->assertStringNotContainsString('<?php', $image->bytes);
    }

    public function testExifOrientationIsApplied(): void
    {
        // 40 × 20, moitié gauche rouge, moitié droite bleue, Orientation = 6 : à tourner d'un quart de tour vers la droite.
        $image = new ImageProcessor()->process(__DIR__.'/../fixtures/orientation-6.jpg');

        $this->assertSame([20, 40], [$image->width, $image->height]);
        $pixels = imagecreatefromstring($image->bytes);
        $this->assertInstanceOf(\GdImage::class, $pixels);
        // La gauche passe en haut.
        $this->assertGreaterThan(200, imagecolorat($pixels, 10, 5) >> 16 & 0xFF, 'Le haut doit être rouge.');
        $this->assertGreaterThan(200, imagecolorat($pixels, 10, 35) & 0xFF, 'Le bas doit être bleu.');
    }

    public function testMetadataIsRemoved(): void
    {
        $source = __DIR__.'/../fixtures/orientation-6.jpg';
        $this->assertArrayHasKey('GPSLatitude', (array) exif_read_data($source));

        $image = new ImageProcessor()->process($source);

        $exif = (array) @exif_read_data('data://image/jpeg;base64,'.base64_encode($image->bytes));
        $this->assertArrayNotHasKey('Orientation', $exif);
        $this->assertSame([], array_filter(array_keys($exif), static fn (int|string $key): bool => str_starts_with((string) $key, 'GPS')));
        $this->assertStringNotContainsString('Exif', $image->bytes);
    }

    public function testThumbnailKeepsRatioAndNeverEnlarges(): void
    {
        $processor = new ImageProcessor();

        $reduced = $processor->thumbnail(ImageFactory::jpeg(1000, 500), ThumbnailSize::Small);
        $small = $processor->thumbnail(ImageFactory::jpeg(40, 30), ThumbnailSize::Small);
        $large = $processor->thumbnail(ImageFactory::jpeg(2000, 1000), ThumbnailSize::Large);
        $notEnlarged = $processor->thumbnail(ImageFactory::jpeg(1000, 500), ThumbnailSize::Large);

        $this->assertSame('image/webp', new \finfo(\FILEINFO_MIME_TYPE)->buffer($reduced));
        $this->assertSame([400, 200], \array_slice((array) getimagesizefromstring($reduced), 0, 2));
        $this->assertSame([40, 30], \array_slice((array) getimagesizefromstring($small), 0, 2));
        $this->assertSame([1600, 800], \array_slice((array) getimagesizefromstring($large), 0, 2));
        $this->assertSame([1000, 500], \array_slice((array) getimagesizefromstring($notEnlarged), 0, 2));
    }

    /**
     * Des octets en trop entre deux segments : libjpeg les signale et les saute. Certains appareils et logiciels
     * en écrivent ; la photo est entière et doit être gardée.
     */
    public function testJpegWithExtraBytesBetweenSegmentsIsAccepted(): void
    {
        $bytes = (string) file_get_contents(ImageFactory::jpeg(400, 300));
        // GD écrit SOI (2 octets), puis le segment APP0 : marqueur (2 octets) et longueur (2 octets, marqueur exclu).
        $afterApp0 = 4 + (int) unpack('n', $bytes, 4)[1];
        $path = ImageFactory::rename(ImageFactory::empty(), 'appareil.jpg');
        file_put_contents($path, substr($bytes, 0, $afterApp0)."\0\0".substr($bytes, $afterApp0));

        $image = new ImageProcessor()->process($path);

        $this->assertSame([400, 300], [$image->width, $image->height]);
    }

    /**
     * Un profil de couleur ICC illisible : libpng avertit, mais les pixels sont entiers. Le profil disparaît au ré-encodage.
     */
    public function testPngWithBrokenColorProfileIsAccepted(): void
    {
        $bytes = (string) file_get_contents(ImageFactory::png(400, 300));
        $data = "ICC Profile\0\0".'pas du zlib';
        $iccp = pack('N', \strlen($data)).'iCCP'.$data.pack('N', crc32('iCCP'.$data));
        $path = ImageFactory::rename(ImageFactory::empty(), 'export.png');
        // Juste après la signature (8 octets) et le segment IHDR (25 octets).
        file_put_contents($path, substr($bytes, 0, 33).$iccp.substr($bytes, 33));

        $image = new ImageProcessor()->process($path);

        $this->assertSame([400, 300], [$image->width, $image->height]);
        $this->assertStringNotContainsString('iCCP', $image->bytes);
    }

    #[DataProvider('truncatedLengths')]
    public function testUnreadableFileIsRejected(float $keptPart): void
    {
        $bytes = (string) file_get_contents(ImageFactory::jpeg(400, 300));
        $path = ImageFactory::rename(ImageFactory::empty(), 'tronque.jpg');
        file_put_contents($path, substr($bytes, 0, (int) (\strlen($bytes) * $keptPart)));

        $this->expectException(PhotoRejected::class);
        $this->expectExceptionMessage('Ce fichier est vide ou abîmé.');

        new ImageProcessor()->process($path);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function truncatedLengths(): iterable
    {
        yield 'en-tête coupé' => [0.05];
        yield 'pixels coupés' => [0.7];
    }
}
