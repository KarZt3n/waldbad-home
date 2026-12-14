<?php

namespace App\Data\Media\Image;

/**
 * GD verwirft eingebettete Farbprofile. Fotos aus Handys (Display P3) oder Kameras (Adobe RGB)
 * würden ohne Profil als sRGB gelesen und wirkten blass; deshalb wird das ICC-Profil des
 * Originals byteweise in die erzeugte WebP-Datei übernommen.
 */
final readonly class IccProfileTransfer
{
    private const int WEBP_ICC_FLAG = 0x20;

    public function extract(string $path, string $mimeType): ?string
    {
        $contents = @file_get_contents($path);
        if ($contents === false) {
            return null;
        }
        $profile = match ($mimeType) {
            'image/jpeg' => $this->fromJpeg($contents),
            'image/png' => $this->fromPng($contents),
            'image/webp' => $this->fromWebp($contents),
            default => null,
        };

        return $profile === '' ? null : $profile;
    }

    /**
     * Ergänzt den erweiterten WebP-Kopf (VP8X) um das ICCP-Chunk; Pixel bleiben unverändert.
     */
    public function embedIntoWebp(string $webpPath, string $profile, int $width, int $height): bool
    {
        $contents = @file_get_contents($webpPath);
        if ($contents === false || !str_starts_with($contents, 'RIFF') || substr($contents, 8, 4) !== 'WEBP') {
            return false;
        }
        $chunks = $this->chunks($contents, 12);
        if ($chunks === null || $chunks === [] || $this->hasChunk($chunks, 'ICCP')) {
            return false;
        }

        if ($chunks[0][0] === 'VP8X') {
            $header = $chunks[0][1];
            $header[0] = chr((ord($header[0]) | self::WEBP_ICC_FLAG) & 0xFF);
            $rest = array_slice($chunks, 1);
        } else {
            $header = chr(self::WEBP_ICC_FLAG)."\0\0\0".$this->uint24($width - 1).$this->uint24($height - 1);
            $rest = $chunks;
        }

        $body = 'WEBP'.$this->chunk('VP8X', $header).$this->chunk('ICCP', $profile);
        foreach ($rest as [$type, $data]) {
            $body .= $this->chunk($type, $data);
        }

        return file_put_contents($webpPath, 'RIFF'.pack('V', strlen($body)).$body) !== false;
    }

    /** ICC-Profile stehen in APP2-Segmenten, große Profile verteilt auf mehrere nummerierte Teile. */
    private function fromJpeg(string $contents): ?string
    {
        if (!str_starts_with($contents, "\xFF\xD8")) {
            return null;
        }
        $parts = [];
        $offset = 2;
        $length = strlen($contents);
        while ($offset + 4 <= $length && $contents[$offset] === "\xFF") {
            $marker = ord($contents[$offset + 1]);
            if ($marker === 0xDA || $marker === 0xD9) {
                break;
            }
            $segmentLength = $this->uint16BigEndian($contents, $offset + 2);
            if ($segmentLength < 2) {
                return null;
            }
            $segment = substr($contents, $offset + 4, $segmentLength - 2);
            if ($marker === 0xE2 && str_starts_with($segment, "ICC_PROFILE\0") && strlen($segment) > 14) {
                $parts[ord($segment[12])] = substr($segment, 14);
            }
            $offset += 2 + $segmentLength;
        }
        if ($parts === []) {
            return null;
        }
        ksort($parts);

        return implode('', $parts);
    }

    private function fromPng(string $contents): ?string
    {
        if (!str_starts_with($contents, "\x89PNG\r\n\x1a\n")) {
            return null;
        }
        $offset = 8;
        $length = strlen($contents);
        while ($offset + 8 <= $length) {
            $chunkLength = $this->uint32BigEndian($contents, $offset);
            $type = substr($contents, $offset + 4, 4);
            if ($type === 'IDAT' || $type === 'IEND') {
                return null;
            }
            if ($type === 'iCCP') {
                $data = substr($contents, $offset + 8, $chunkLength);
                $nameEnd = strpos($data, "\0");
                if ($nameEnd === false) {
                    return null;
                }
                // Nach dem Profilnamen folgen ein Byte Kompressionsverfahren (0 = zlib) und die Daten.
                $profile = @gzuncompress(substr($data, $nameEnd + 2));

                return $profile === false ? null : $profile;
            }
            $offset += 12 + $chunkLength;
        }

        return null;
    }

    private function fromWebp(string $contents): ?string
    {
        if (!str_starts_with($contents, 'RIFF') || substr($contents, 8, 4) !== 'WEBP') {
            return null;
        }
        foreach ($this->chunks($contents, 12) ?? [] as [$type, $data]) {
            if ($type === 'ICCP') {
                return $data;
            }
        }

        return null;
    }

    /**
     * @return list<array{string, string}>|null Typ und Daten je Chunk; null bei beschädigter Datei
     */
    private function chunks(string $contents, int $offset): ?array
    {
        $chunks = [];
        $length = strlen($contents);
        while ($offset + 8 <= $length) {
            $type = substr($contents, $offset, 4);
            $size = unpack('V', substr($contents, $offset + 4, 4));
            if ($size === false || !is_int($size[1]) || $offset + 8 + $size[1] > $length) {
                return null;
            }
            $chunks[] = [$type, substr($contents, $offset + 8, $size[1])];
            $offset += 8 + $size[1] + ($size[1] % 2);
        }

        return $chunks;
    }

    /**
     * @param list<array{string, string}> $chunks
     */
    private function hasChunk(array $chunks, string $type): bool
    {
        foreach ($chunks as [$chunkType]) {
            if ($chunkType === $type) {
                return true;
            }
        }

        return false;
    }

    private function chunk(string $type, string $data): string
    {
        return $type.pack('V', strlen($data)).$data.(strlen($data) % 2 === 1 ? "\0" : '');
    }

    private function uint24(int $value): string
    {
        return substr(pack('V', $value), 0, 3);
    }

    private function uint16BigEndian(string $contents, int $offset): int
    {
        return (ord($contents[$offset]) << 8) | ord($contents[$offset + 1]);
    }

    private function uint32BigEndian(string $contents, int $offset): int
    {
        $value = unpack('N', substr($contents, $offset, 4));

        return $value !== false && is_int($value[1]) ? $value[1] : 0;
    }
}
