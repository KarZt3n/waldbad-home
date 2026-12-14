<?php

namespace App\Logic\Media\Library;

use App\Logic\Media\Library\Model\MediaFile;
use App\Logic\Media\Library\Model\MediaFolder;
use App\Logic\Media\Library\Model\MediaUpload;

/** Dateien und Ordner unterhalb von `/uploads`; Ordnerpfade sind relativ, `''` ist die Wurzel. */
interface MediaLibraryStorageInterface
{
    /**
     * @return list<MediaFolder>
     */
    public function folders(): array;

    public function folderExists(string $path): bool;

    public function createFolder(string $path): MediaFolder;

    public function deleteFolder(string $path): void;

    /**
     * @return list<MediaFile> neueste zuerst
     */
    public function files(string $folderPath, bool $recursive): array;

    public function find(string $url): ?MediaFile;

    public function store(string $folderPath, MediaUpload $upload): MediaFile;

    /** Überschreibt die Datei unter derselben URL; der Dateityp muss gleich bleiben. */
    public function overwrite(string $url, MediaUpload $upload): MediaFile;

    /**
     * Ersetzt ein Bild durch ein hochgeladenes Bild und behält den Dateinamen. Bleibt die Endung gleich,
     * wird unter derselben URL überschrieben; sonst entsteht daneben eine Datei mit neuer Endung, und
     * das alte Bild bleibt bestehen, bis der Aufrufer es löscht. Lehnt Uploads ab, die kein Bild sind.
     */
    public function replaceImage(string $url, MediaUpload $upload): MediaFile;

    /** Verschiebt die Datei samt Metadaten; bei Namensgleichheit erhält sie im Zielordner einen freien Namen. */
    public function move(string $url, string $targetFolderPath): MediaFile;

    /**
     * Benennt die Datei samt Metadaten im selben Ordner um. `$filename` ist ohne Endung und wird wie
     * beim Hochladen in einen URL-tauglichen Namen umgewandelt; die Endung bleibt. Ist der Name im
     * Ordner bereits vergeben, wird abgelehnt.
     */
    public function rename(string $url, string $filename): MediaFile;

    public function delete(string $url): void;
}
