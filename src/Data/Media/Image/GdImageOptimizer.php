<?php

namespace App\Data\Media\Image;

/**
 * Wandelt hochgeladene JPEG-, PNG- und WebP-Bilder in verlustbehaftetes WebP um und begrenzt die
 * längere Kante. Der Webspace liefert nur wenige 100 KB/s pro Verbindung aus; unverändert
 * hochgeladene Fotos (z. B. verlustfreies WebP mit fast 1 MB) bremsen öffentliche Seiten sonst
 * um viele Sekunden.
 *
 * Kleine Dateien (Logos, Symbole) bremsen kaum und behalten ihr Originalformat. Ohne passende
 * GD-Unterstützung, bei zu wenig Arbeitsspeicher oder wenn das Ergebnis nicht kleiner wäre, bleibt
 * das Original ebenfalls unverändert. GIFs bleiben immer unverändert, weil GD
 * Animationen verliert.
 */
final readonly class GdImageOptimizer
{
    private const int MAX_EDGE = 2400;
    private const int QUALITY = 82;
    private const int MIN_FILE_SIZE = 100_000;
    // GD hält Truecolor-Bilder mit 4 Byte je Pixel; beim Verkleinern liegen Quelle und Ziel gleichzeitig im Speicher.
    private const int BYTES_PER_PIXEL = 10;

    public function __construct(private IccProfileTransfer $iccProfiles = new IccProfileTransfer())
    {
    }

    public function optimize(string $path, string $mimeType): ?OptimizedImageFile
    {
        if (!in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true) || !$this->isSupported($mimeType)) {
            return null;
        }
        $size = @getimagesize($path);
        $originalSize = filesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $originalSize === false || !$this->hasMemoryFor($size[0] * $size[1])) {
            return null;
        }
        if ($originalSize < self::MIN_FILE_SIZE && max($size[0], $size[1]) <= self::MAX_EDGE) {
            return null;
        }

        $profile = $this->iccProfiles->extract($path, $mimeType);
        $image = $this->load($path, $mimeType);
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

        $target = tempnam(sys_get_temp_dir(), 'waldbad-webp-');
        if ($target === false) {
            return null;
        }
        $width = imagesx($image);
        $height = imagesy($image);
        $written = imagewebp($image, $target, self::QUALITY)
            && ($profile === null || $this->iccProfiles->embedIntoWebp($target, $profile, $width, $height));
        clearstatcache(true, $target);
        if (!$written || ($optimizedSize = filesize($target)) === false || $optimizedSize === 0) {
            @unlink($target);

            return null;
        }
        // Gut komprimierte Grafiken mit wenigen Farben wären als verlustbehaftetes WebP teils größer.
        if ($optimizedSize >= $originalSize) {
            @unlink($target);

            return null;
        }

        return new OptimizedImageFile($target, $width, $height);
    }

    private function isSupported(string $mimeType): bool
    {
        if (!function_exists('imagewebp')) {
            return false;
        }

        return match ($mimeType) {
            'image/jpeg' => function_exists('imagecreatefromjpeg'),
            'image/png' => function_exists('imagecreatefrompng'),
            default => function_exists('imagecreatefromwebp'),
        };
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

    private function load(string $path, string $mimeType): ?\GdImage
    {
        $image = match ($mimeType) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };
        if ($image === false) {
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
