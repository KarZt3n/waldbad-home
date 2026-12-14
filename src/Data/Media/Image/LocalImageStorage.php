<?php

namespace App\Data\Media\Image;

use App\Data\Media\Image\Entity\StoredImageEntity;
use App\Data\Media\Library\UploadDirectory;
use App\Logic\Common\Exception\BusinessRuleViolationException;
use App\Logic\Common\IdentifierGeneratorInterface;
use App\Logic\Media\Image\ImageStorageInterface;
use App\Logic\Media\Image\Model\ImageDimensions;
use App\Logic\Media\Image\Model\ImageUpload;
use App\Logic\Media\Image\Model\StoredImage;
use Doctrine\ORM\EntityManagerInterface;

readonly class LocalImageStorage implements ImageStorageInterface
{
    private const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/bmp' => 'bmp',
        'image/x-ms-bmp' => 'bmp',
        'image/avif' => 'avif',
    ];

    public function __construct(
        private IdentifierGeneratorInterface $identifierGenerator,
        private EntityManagerInterface $entityManager,
        private UploadDirectory $uploads,
        private string $mediaUploadDirectory,
        private GdImageOptimizer $imageOptimizer,
    ) {
    }

    public function store(ImageUpload $upload): StoredImage
    {
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->temporaryPath);
        if (!is_string($mimeType) || !isset(self::EXTENSIONS[$mimeType])) {
            throw new BusinessRuleViolationException('Erlaubt sind ausschließlich JPEG-, PNG-, WebP-, GIF-, BMP- und AVIF-Bilder.');
        }

        $dimensions = getimagesize($upload->temporaryPath);
        if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new BusinessRuleViolationException('Die hochgeladene Datei ist kein gültiges Bild.');
        }

        if (!is_dir($this->mediaUploadDirectory)
            && !mkdir($this->mediaUploadDirectory, 0775, true)
            && !is_dir($this->mediaUploadDirectory)) {
            throw new \RuntimeException('Das Medienverzeichnis konnte nicht angelegt werden.');
        }

        $width = $dimensions[0];
        $height = $dimensions[1];
        $optimized = $upload->convertToWebp ? $this->imageOptimizer->convertToWebp($upload->temporaryPath, $mimeType) : null;
        if ($optimized !== null) {
            $mimeType = OptimizedImageFile::MIME_TYPE;
            $width = $optimized->width;
            $height = $optimized->height;
        }

        $filename = $this->uploads->availableFilename($this->mediaUploadDirectory, $upload->originalName, self::EXTENSIONS[$mimeType]);
        $target = $this->mediaUploadDirectory.DIRECTORY_SEPARATOR.$filename;
        if ($optimized !== null) {
            $optimized->moveTo($target);
            @unlink($upload->temporaryPath);
        } elseif (!move_uploaded_file($upload->temporaryPath, $target) && !rename($upload->temporaryPath, $target)) {
            throw new \RuntimeException('Das Bild konnte nicht gespeichert werden.');
        }
        $source = $this->normalizeSource($upload->source);
        $url = $this->uploads->urlFromPath($target);
        $now = new \DateTimeImmutable();
        $entity = new StoredImageEntity(
            id: $this->identifierGenerator->generate(),
            url: $url,
            originalName: $optimized?->originalNameFor($upload->originalName) ?? basename($upload->originalName),
            mimeType: $mimeType,
            size: filesize($target) ?: $upload->size,
            width: $width,
            height: $height,
            source: $source,
            createdAt: $now,
            updatedAt: $now,
        );
        try {
            $this->entityManager->persist($entity);
            $this->entityManager->flush();
        } catch (\Throwable $exception) {
            @unlink($target);

            throw $exception;
        }

        return $this->storedImage($entity);
    }

    public function all(): array
    {
        return $this->images(200);
    }

    /**
     * @return list<StoredImage>
     */
    private function images(?int $limit): array
    {
        $paths = $this->uploads->files('', true);
        usort($paths, static fn (string $left, string $right): int => filemtime($right) <=> filemtime($left));
        $images = [];
        $legacySourcePaths = [];
        $metadataImported = false;
        foreach ($paths as $path) {
            if ($limit !== null && count($images) >= $limit) {
                break;
            }

            $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
            if (!is_string($mimeType) || !isset(self::EXTENSIONS[$mimeType])) {
                continue;
            }
            $dimensions = getimagesize($path);
            $size = filesize($path);
            if ($dimensions === false || $size === false) {
                continue;
            }

            $filename = basename($path);
            $url = $this->uploads->urlFromPath($path);
            $entity = $this->entityManager->getRepository(StoredImageEntity::class)->findOneBy(['url' => $url]);
            if (!$entity instanceof StoredImageEntity) {
                $now = new \DateTimeImmutable();
                $entity = new StoredImageEntity(
                    id: $this->identifierGenerator->generate(),
                    url: $url,
                    originalName: $filename,
                    mimeType: $mimeType,
                    size: $size,
                    width: $dimensions[0],
                    height: $dimensions[1],
                    source: $this->readLegacySource($path),
                    createdAt: $now,
                    updatedAt: $now,
                );
                $this->entityManager->persist($entity);
                $legacySourcePaths[] = $this->legacySourcePath($path);
                $metadataImported = true;
            }
            $images[] = $this->storedImage($entity);
        }
        if ($metadataImported) {
            $this->entityManager->flush();
        }
        foreach ($legacySourcePaths as $legacySourcePath) {
            if (is_file($legacySourcePath)) {
                @unlink($legacySourcePath);
            }
        }

        return $images;
    }

    public function dimensions(array $urls): array
    {
        $dimensions = [];
        foreach ($urls as $url) {
            $path = $this->uploads->filePathFromUrl($url);
            if ($path === null || !in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), [...self::EXTENSIONS, 'jpeg'], true)) {
                continue;
            }
            // Eine beschädigte Datei darf die öffentliche Seite nicht stören; sie bekommt nur keine Maße.
            $size = @getimagesize($path);
            if ($size !== false && $size[0] > 0 && $size[1] > 0) {
                $dimensions[$url] = new ImageDimensions($size[0], $size[1]);
            }
        }

        return $dimensions;
    }

    public function updateSource(string $url, ?string $source): StoredImage
    {
        $path = $this->imagePathFromUrl($url);
        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $dimensions = getimagesize($path);
        $size = filesize($path);
        if (!is_string($mimeType) || !isset(self::EXTENSIONS[$mimeType]) || $dimensions === false || $size === false) {
            throw new BusinessRuleViolationException('Das ausgewählte Bibliotheksbild ist ungültig.');
        }
        $normalizedSource = $this->normalizeSource($source);
        $entity = $this->entityManager->getRepository(StoredImageEntity::class)->findOneBy(['url' => $url]);
        $now = new \DateTimeImmutable();
        if (!$entity instanceof StoredImageEntity) {
            $entity = new StoredImageEntity(
                id: $this->identifierGenerator->generate(),
                url: $url,
                originalName: basename($path),
                mimeType: $mimeType,
                size: $size,
                width: $dimensions[0],
                height: $dimensions[1],
                source: $normalizedSource,
                createdAt: $now,
                updatedAt: $now,
            );
            $this->entityManager->persist($entity);
        } else {
            $entity->updateFileMetadata($entity->getOriginalName(), $mimeType, $size, $dimensions[0], $dimensions[1], $now);
            $entity->updateSource($normalizedSource, $now);
        }
        $this->entityManager->flush();

        return $this->storedImage($entity);
    }

    public function synchronizeMetadata(): int
    {
        return count($this->images(null));
    }

    private function imagePathFromUrl(string $url): string
    {
        return $this->uploads->filePathFromUrl($url)
            ?? throw new BusinessRuleViolationException('Das Bibliotheksbild wurde nicht gefunden.');
    }

    private function legacySourcePath(string $imagePath): string
    {
        return $imagePath.'.source.txt';
    }

    private function readLegacySource(string $imagePath): ?string
    {
        $sourcePath = $this->legacySourcePath($imagePath);
        if (!is_file($sourcePath)) {
            return null;
        }
        $source = file_get_contents($sourcePath);

        return $source === false ? null : $this->normalizeSource($source);
    }

    private function storedImage(StoredImageEntity $entity): StoredImage
    {
        return new StoredImage(
            url: $entity->getUrl(),
            originalName: $entity->getOriginalName(),
            mimeType: $entity->getMimeType(),
            size: $entity->getSize(),
            width: $entity->getWidth(),
            height: $entity->getHeight(),
            source: $entity->getSource(),
        );
    }

    private function normalizeSource(?string $source): ?string
    {
        if ($source === null || trim($source) === '') {
            return null;
        }
        $source = trim(strip_tags($source));
        if (mb_strlen($source) > 300) {
            throw new BusinessRuleViolationException('Die Bildquelle darf höchstens 300 Zeichen lang sein.');
        }

        return $source;
    }
}
