<?php

namespace App\Tests\Integration\Data\Media\Image;

use App\Data\Media\Image\GdImageOptimizer;
use App\Data\Media\Image\IccProfileTransfer;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

#[RequiresFunction('imagewebp')]
final class GdImageOptimizerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/waldbad-image-optimizer-'.bin2hex(random_bytes(4));
        (new Filesystem())->mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testConvertsLosslessWebpIntoMuchSmallerLossyWebp(): void
    {
        $path = $this->directory.'/portrait.webp';
        imagewebp($this->photo(767, 1063), $path, IMG_WEBP_LOSSLESS);

        $optimized = (new GdImageOptimizer())->convertToWebp($path, 'image/webp');

        self::assertNotNull($optimized);
        self::assertSame([767, 1063], [$optimized->width, $optimized->height]);
        self::assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->file($optimized->path));
        self::assertLessThan(filesize($path) / 3, filesize($optimized->path));
        unlink($optimized->path);
    }

    public function testLimitsLongestEdgeAndKeepsAspectRatio(): void
    {
        $path = $this->directory.'/panorama.jpg';
        imagejpeg($this->photo(3600, 1200), $path, 95);

        $optimized = (new GdImageOptimizer())->convertToWebp($path, 'image/jpeg');

        self::assertNotNull($optimized);
        self::assertSame([2400, 800], [$optimized->width, $optimized->height]);
        self::assertSame([2400, 800], array_slice(getimagesize($optimized->path) ?: [], 0, 2));
        unlink($optimized->path);
    }

    public function testKeepsTransparencyOfPngImages(): void
    {
        $image = $this->photo(800, 600);
        imagealphablending($image, false);
        // Truecolor-Farbwert mit voller Transparenz (Alpha 127) in den obersten Bits.
        imagefilledrectangle($image, 0, 0, 99, 99, 127 << 24);
        imagesavealpha($image, true);
        $path = $this->directory.'/logo.png';
        imagepng($image, $path);

        $optimized = (new GdImageOptimizer())->convertToWebp($path, 'image/png');

        self::assertNotNull($optimized);
        $converted = imagecreatefromwebp($optimized->path);
        self::assertNotFalse($converted);
        self::assertSame(127, (imagecolorat($converted, 10, 10) >> 24) & 0x7F);
        unlink($optimized->path);
    }

    public function testKeepsColorProfileOfJpegPhotos(): void
    {
        $path = $this->directory.'/handyfoto.jpg';
        imagejpeg($this->photo(800, 600), $path, 95);
        $profile = $this->fakeProfile();
        $jpeg = (string) file_get_contents($path);
        $segment = "ICC_PROFILE\0\x01\x01".$profile;
        file_put_contents($path, "\xFF\xD8\xFF\xE2".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2));

        $optimized = (new GdImageOptimizer())->convertToWebp($path, 'image/jpeg');

        self::assertNotNull($optimized);
        self::assertSame($profile, (new IccProfileTransfer())->extract($optimized->path, 'image/webp'));
        self::assertNotFalse(imagecreatefromwebp($optimized->path));
        unlink($optimized->path);
    }

    public function testKeepsColorProfileOfTransparentPngImages(): void
    {
        $image = $this->photo(800, 600);
        imagealphablending($image, false);
        imagefilledrectangle($image, 0, 0, 99, 99, 127 << 24);
        imagesavealpha($image, true);
        $path = $this->directory.'/grafik.png';
        imagepng($image, $path);
        $profile = $this->fakeProfile();
        $png = (string) file_get_contents($path);
        // Unkomprimiert gespeichert, weil libpng sehr kurze zlib-Daten als „too short“ bemängelt.
        $iccp = 'iCCP'."P3\0\0".gzcompress($profile, 0);
        // Das iCCP-Chunk muss vor den Bilddaten stehen, also direkt nach dem 25 Byte langen IHDR samt Signatur.
        $chunk = pack('N', strlen($iccp) - 4).$iccp.pack('N', crc32($iccp));
        file_put_contents($path, substr($png, 0, 33).$chunk.substr($png, 33));

        $optimized = (new GdImageOptimizer())->convertToWebp($path, 'image/png');

        self::assertNotNull($optimized);
        self::assertSame($profile, (new IccProfileTransfer())->extract($optimized->path, 'image/webp'));
        $converted = imagecreatefromwebp($optimized->path);
        self::assertNotFalse($converted);
        self::assertSame(127, (imagecolorat($converted, 10, 10) >> 24) & 0x7F);
        unlink($optimized->path);
    }

    public function testKeepsSmallFilesInTheirOriginalFormat(): void
    {
        $path = $this->directory.'/klein.webp';
        imagewebp($this->photo(600, 400), $path, 40);

        self::assertNull((new GdImageOptimizer())->convertToWebp($path, 'image/webp'));
    }

    public function testConvertsSmallJpegAndCommonFormats(): void
    {
        $optimizer = new GdImageOptimizer();
        $image = $this->photo(200, 100);
        $files = ['klein.jpg' => 'image/jpeg', 'standbild.gif' => 'image/gif', 'scan.bmp' => 'image/bmp', 'modern.avif' => 'image/avif'];
        imagejpeg($image, $this->directory.'/klein.jpg', 70);
        imagegif($image, $this->directory.'/standbild.gif');
        imagebmp($image, $this->directory.'/scan.bmp');
        if (function_exists('imageavif')) {
            imageavif($image, $this->directory.'/modern.avif');
        } else {
            unset($files['modern.avif']);
        }

        foreach ($files as $filename => $mimeType) {
            $optimized = $optimizer->convertToWebp($this->directory.'/'.$filename, $mimeType);

            self::assertNotNull($optimized, $filename);
            self::assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->file($optimized->path), $filename);
            self::assertSame([200, 100], [$optimized->width, $optimized->height], $filename);
            unlink($optimized->path);
        }
    }

    public function testStoresSimpleGraphicsLosslessAndPhotosLossy(): void
    {
        $graphic = imagecreatetruecolor(400, 200);
        self::assertNotFalse($graphic);
        imagefilledrectangle($graphic, 0, 0, 399, 199, 0xFFFFFF);
        imagefilledrectangle($graphic, 20, 20, 200, 120, 0x2E7D32);
        imagepng($graphic, $this->directory.'/logo.png');
        imagepng($this->photo(400, 200), $this->directory.'/foto.png');

        $logo = (new GdImageOptimizer())->convertToWebp($this->directory.'/logo.png', 'image/png');
        $photo = (new GdImageOptimizer())->convertToWebp($this->directory.'/foto.png', 'image/png');

        self::assertNotNull($logo);
        self::assertNotNull($photo);
        self::assertStringContainsString('VP8L', (string) file_get_contents($logo->path, length: 40));
        self::assertStringContainsString('VP8 ', (string) file_get_contents($photo->path, length: 40));
        unlink($logo->path);
        unlink($photo->path);
    }

    public function testLeavesAnimatedGifAndBrokenImagesUntouched(): void
    {
        $frame = $this->directory.'/frame.gif';
        imagegif($this->photo(40, 30), $frame);
        $single = (string) file_get_contents($frame);
        // Zwei Bildblöcke mit Steuerdaten genügen, damit die Datei als Animation gilt.
        $control = "\x21\xF9\x04\x00\x0A\x00\x00\x00";
        $imageStart = (int) strpos($single, "\x2C");
        $frameData = substr($single, $imageStart, -1);
        $animation = $this->directory.'/animation.gif';
        file_put_contents($animation, substr($single, 0, $imageStart).$control.$frameData.$control.$frameData.';');
        $broken = $this->directory.'/kaputt.jpg';
        file_put_contents($broken, "\xFF\xD8\xFF\xE0kein Bild");

        self::assertNull((new GdImageOptimizer())->convertToWebp($animation, 'image/gif'));
        self::assertNull((new GdImageOptimizer())->convertToWebp($broken, 'image/jpeg'));
        self::assertNull((new GdImageOptimizer())->convertToWebp($frame, 'application/pdf'));
    }

    /** Minimales ICC-Profil: 128 Byte Kopf und ein Weißpunkt-Tag. */
    private function fakeProfile(): string
    {
        $xyz = pack('NNN', 0xF6D6, 0x10000, 0xD32D);
        $header = pack('N', 164).'test'.pack('N', 0x02100000).'mntrRGB XYZ '.str_repeat("\0", 12).'acsp'.str_repeat("\0", 28).$xyz;

        return str_pad($header, 128, "\0").pack('N', 1).'wtpt'.pack('NN', 144, 20).'XYZ '.pack('N', 0).$xyz;
    }

    /**
     * Verlauf mit Rauschen, damit sich das Bild wie ein Foto komprimieren lässt.
     *
     * @param positive-int $width
     * @param positive-int $height
     */
    private function photo(int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        self::assertNotFalse($image);
        mt_srand(42);
        for ($y = 0; $y < $height; $y += 2) {
            for ($x = 0; $x < $width; $x += 2) {
                $red = min(255, intdiv(255 * $x, $width) + mt_rand(0, 20));
                $green = min(255, intdiv(255 * $y, $height) + mt_rand(0, 20));
                $color = $red << 16 | $green << 8 | mt_rand(80, 120);
                imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, $color);
            }
        }

        return $image;
    }
}
