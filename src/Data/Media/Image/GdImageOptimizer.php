<?php

namespace App\Data\Media\Image;

/**
 * Wandelt hochgeladene Bilder (JPEG, PNG, GIF, BMP, AVIF, WebP) in WebP um und begrenzt die längere
 * Kante. Der Webspace liefert nur wenige 100 KB/s pro Verbindung aus; unverändert hochgeladene
 * Fotos bremsen öffentliche Seiten sonst um viele Sekunden.
 *
 * Fotos werden verlustbehaftet gespeichert. Grafiken (PNG, GIF, BMP) bleiben verlustfrei, solange
 * das nicht deutlich größer wird, damit Schrift und Kanten in Logos scharf bleiben. Bereits als
 * WebP hochgeladene Bilder werden nur neu kodiert, wenn sie groß sind und dadurch kleiner werden.
 *
 * Animierte GIFs, Bilder ohne passende GD-Unterstützung oder mit zu wenig Arbeitsspeicher bleiben
 * unverändert (Rückgabe null).
 */
final readonly class GdImageOptimizer
{
    private const int MAX_EDGE = 2400;
    private const int QUALITY = 82;
    private const int MIN_WEBP_FILE_SIZE = 100_000;
    // Verlustfrei lohnt sich für Grafiken, solange es höchstens um diesen Faktor größer ist als verlustbehaftet.
    private const float LOSSLESS_SIZE_TOLERANCE = 1.5;
    // GD hält Truecolor-Bilder mit 4 Byte je Pixel; beim Verkleinern liegen Quelle und Ziel gleichzeitig im Speicher.
    private const int BYTES_PER_PIXEL = 10;
    private const array LOADERS = [
        'image/jpeg' => 'imagecreatefromjpeg',
        'image/png' => 'imagecreatefrompng',
        'image/gif' => 'imagecreatefromgif',
        'image/bmp' => 'imagecreatefrombmp',
        'image/avif' => 'imagecreatefromavif',
        'image/webp' => 'imagecreatefromwebp',
    ];
    private const array GRAPHIC_TYPES = ['image/png', 'image/gif', 'image/bmp'];

    public function __construct(private IccProfileTransfer $iccProfiles = new IccProfileTransfer())
    {
    }

    public function convertToWebp(string $path, string $mimeType): ?OptimizedImageFile
    {
        $mimeType = $mimeType === 'image/x-ms-bmp' ? 'image/bmp' : $mimeType;
        $loader = self::LOADERS[$mimeType] ?? null;
        if ($loader === null || !function_exists($loader) || !function_exists('imagewebp')) {
            return null;
        }
        $size = @getimagesize($path);
        $originalSize = filesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $originalSize === false || !$this->hasMemoryFor($size[0] * $size[1])) {
            return null;
        }
        $isWebp = $mimeType === 'image/webp';
        if ($isWebp && $originalSize < self::MIN_WEBP_FILE_SIZE && max($size[0], $size[1]) <= self::MAX_EDGE) {
            return null;
        }
        if ($mimeType === 'image/gif' && $this->isAnimatedGif($path)) {
            return null;
        }

        $profile = $this->iccProfiles->extract($path, $mimeType);
        $image = $this->load($mimeType, $path);
        if ($image === null) {
            return null;
        }
        if ($mimeType === 'image/jpeg') {
            $image = $this->applyExifOrientation($image, $path);
        }
        $resized = $this->limitEdges($image);
        if ($resized !== null) {
            $image = $resized;
        }

        $target = $this->encode($image, in_array($mimeType, self::GRAPHIC_TYPES, true));
        if ($target === null) {
            return null;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        if ($profile !== null && !$this->iccProfiles->embedIntoWebp($target, $profile, $width, $height)) {
            @unlink($target);

            return null;
        }
        clearstatcache(true, $target);
        if ($isWebp && $resized === null && filesize($target) >= $originalSize) {
            @unlink($target);

            return null;
        }

        return new OptimizedImageFile($target, $width, $height);
    }

    private function encode(\GdImage $image, bool $isGraphic): ?string
    {
        $lossy = $this->write($image, self::QUALITY);
        if (!$isGraphic || $lossy === null) {
            return $lossy;
        }
        $lossless = $this->write($image, IMG_WEBP_LOSSLESS);
        if ($lossless === null) {
            return $lossy;
        }
        if (filesize($lossless) <= filesize($lossy) * self::LOSSLESS_SIZE_TOLERANCE) {
            @unlink($lossy);

            return $lossless;
        }
        @unlink($lossless);

        return $lossy;
    }

    private function write(\GdImage $image, int $quality): ?string
    {
        $target = tempnam(sys_get_temp_dir(), 'waldbad-webp-');
        if ($target === false) {
            return null;
        }
        clearstatcache(true, $target);
        if (!imagewebp($image, $target, $quality) || !filesize($target)) {
            @unlink($target);

            return null;
        }

        return $target;
    }

    private function hasMemoryFor(int $pixels): bool
    {
        $limit = $this->bytes((string) ini_get('memory_limit'));

        return $limit < 0 || memory_get_usage() + $pixels * self::BYTES_PER_PIXEL < $limit;
    }

    private function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /** Mehr als ein Bildblock mit Steuerdaten bedeutet Animation, die GD beim Einlesen verwerfen würde. */
    private function isAnimatedGif(string $path): bool
    {
        $contents = @file_get_contents($path);

        return $contents === false || preg_match_all('#\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $contents) > 1;
    }

    private function load(string $mimeType, string $path): ?\GdImage
    {
        $image = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/bmp' => @imagecreatefrombmp($path),
            'image/avif' => @imagecreatefromavif($path),
            'image/webp' => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$image instanceof \GdImage) {
            return null;
        }
        if (!imageistruecolor($image)) {
            imagepalettetotruecolor($image);
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    /** GD ignoriert die EXIF-Ausrichtung; ohne Drehung lägen Handyfotos nach der Umwandlung quer. */
    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        $exif = @exif_read_data($path);
        $orientation = is_array($exif) && isset($exif['Orientation']) && is_int($exif['Orientation']) ? $exif['Orientation'] : 1;

        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                $image = $rotated;
            }
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    private function limitEdges(\GdImage $image): ?\GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longestEdge = max($width, $height);
        if ($longestEdge <= self::MAX_EDGE) {
            return null;
        }
        $scale = self::MAX_EDGE / $longestEdge;
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($resized === false) {
            return null;
        }
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

        return $resized;
    }
}
