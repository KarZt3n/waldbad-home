<?php

namespace App\Data\Media\Image;

/** Temporäre WebP-Datei, die an die Stelle des hochgeladenen Bildes tritt. */
final readonly class OptimizedImageFile
{
    public const string MIME_TYPE = 'image/webp';
    public const string EXTENSION = 'webp';

    public function __construct(
        public string $path,
        public int $width,
        public int $height,
    ) {
    }

    /** Der angezeigte Originalname bekommt die Endung der umgewandelten Datei, z. B. `foto.jpg` → `foto.webp`. */
    public function originalNameFor(string $uploadedName): string
    {
        return pathinfo(basename($uploadedName), PATHINFO_FILENAME).'.'.self::EXTENSION;
    }

    public function moveTo(string $target): void
    {
        if (!rename($this->path, $target)) {
            @unlink($this->path);

            throw new \RuntimeException('Das Bild konnte nicht gespeichert werden.');
        }
        // tempnam() legt Dateien nur für den Besitzer lesbar an; der Webserver muss sie ausliefern können.
        @chmod($target, 0666 & ~umask());
    }
}
