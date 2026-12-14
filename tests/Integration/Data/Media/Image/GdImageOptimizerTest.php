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

        $optimized = (new GdImageOptimizer())->optimize($path, 'image/webp');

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

        $optimized = (new GdImageOptimizer())->optimize($path, 'image/jpeg');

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

        $optimized = (new GdImageOptimizer())->optimize($path, 'image/png');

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

        $optimized = (new GdImageOptimizer())->optimize($path, 'image/jpeg');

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

        $optimized = (new GdImageOptimizer())->optimize($path, 'image/png');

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

        self::assertNull((new GdImageOptimizer())->optimize($path, 'image/webp'));
    }

    public function testLeavesGifAndBrokenImagesUntouched(): void
    {
        $gif = $this->directory.'/animation.gif';
        imagegif($this->photo(800, 600), $gif);
        $broken = $this->directory.'/kaputt.jpg';
        file_put_contents($broken, "\xFF\xD8\xFF\xE0kein Bild");

        self::assertNull((new GdImageOptimizer())->optimize($gif, 'image/gif'));
        self::assertNull((new GdImageOptimizer())->optimize($broken, 'image/jpeg'));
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
