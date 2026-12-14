<?php

namespace App\Logic\Media\Library\UseCase;

use App\Logic\Media\Library\Dto\ReplaceMediaFileRequest;
use App\Logic\Media\Library\Dto\ReplaceMediaFileResponse;
use App\Logic\Media\Library\Exception\MediaFileNotFoundException;
use App\Logic\Media\Library\MediaLibraryStorageInterface;
use App\Logic\Media\Library\MediaUsageSourceInterface;

/**
 * Ein Bild behält beim Ersetzen seinen Dateinamen. Bleibt die Endung gleich (etwa WebP durch WebP),
 * wird es unter derselben URL überschrieben; Browser holen es nach Ablauf ihres kurzen Caches neu.
 * Ändert sich die Endung, werden alle Verweise auf die neue URL umgestellt und danach wird das alte
 * Bild gelöscht. Andere Dateien werden unter derselben URL überschrieben, weil sie meist aus Texten
 * verlinkt sind, deren Verweise die Mediathek nicht kennt.
 */
readonly class ReplaceMediaFileUseCase
{
    public function __construct(
        private MediaLibraryStorageInterface $storage,
        private MediaUsageSourceInterface $usageSource,
    ) {
    }

    public function execute(ReplaceMediaFileRequest $request): ReplaceMediaFileResponse
    {
        $current = $this->storage->find($request->url) ?? throw new MediaFileNotFoundException($request->url);
        $upload = $request->upload->withSource($request->upload->source ?? $current->source);

        if (!$current->isImage()) {
            return new ReplaceMediaFileResponse(file: $this->storage->overwrite($current->url, $upload), updatedReferences: 0);
        }

        $replacement = $this->storage->replaceImage($current->url, $upload);
        if ($replacement->url === $current->url) {
            return new ReplaceMediaFileResponse(file: $replacement, updatedReferences: 0);
        }
        try {
            $updatedReferences = $this->usageSource->replaceReferences($current->url, $replacement->url);
        } catch (\Throwable $exception) {
            // Teilweise umgestellte Verweise zurücksetzen und das neue Bild verwerfen, damit das alte gültig bleibt.
            $this->usageSource->replaceReferences($replacement->url, $current->url);
            $this->storage->delete($replacement->url);

            throw $exception;
        }
        $this->storage->delete($current->url);

        return new ReplaceMediaFileResponse(file: $replacement, updatedReferences: $updatedReferences);
    }
}
