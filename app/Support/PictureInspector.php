<?php

declare(strict_types=1);

namespace App\Support;

/**
 * SEC-08: reads a picture file's own structure, without opening the picture, to say whether it still carries
 * EXIF, XMP or IPTC data (where GPS location lives) and whether it has more than one frame. Used to confirm a
 * cleaned picture really is clean before it is stored.
 */
final class PictureInspector
{
    private const XMP_MARKS = ['http://ns.adobe.com/xap/', 'http://ns.adobe.com/xmp/', 'XML:com.adobe.xmp', 'Raw profile type'];

    /**
     * A file that cannot be read as its type counts as carrying data, so it is never passed as clean.
     *
     * @return array{metadata: bool, animated: bool}
     */
    public static function inspect(string $path, string $mime): array
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return ['metadata' => true, 'animated' => false];
        }

        try {
            return match ($mime) {
                'image/jpeg' => self::jpeg($file),
                'image/png' => self::png($file),
                'image/webp' => self::webp($file),
                'image/gif' => self::gif($file),
                default => ['metadata' => true, 'animated' => false],
            };
        } finally {
            fclose($file);
        }
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function jpeg($file): array
    {
        $found = ['metadata' => false, 'animated' => false];

        if (fread($file, 2) !== "\xFF\xD8") {
            return ['metadata' => true, 'animated' => false];
        }

        while (true) {
            $start = fread($file, 4);

            if (! is_string($start) || strlen($start) < 4 || $start[0] !== "\xFF") {
                return ['metadata' => true, 'animated' => false];
            }

            $marker = ord($start[1]);

            // The picture data starts here; everything that can carry extra details comes before it.
            if ($marker === 0xDA) {
                return $found;
            }

            $length = unpack('n', substr($start, 2))[1] - 2;

            if ($length < 0) {
                return ['metadata' => true, 'animated' => false];
            }

            $head = $length > 0 ? (string) fread($file, min($length, 40)) : '';

            // APP1 holds EXIF and XMP, APP13 holds IPTC.
            if ($marker === 0xE1 && (str_starts_with($head, 'Exif') || self::marked($head))) {
                $found['metadata'] = true;
            }

            if ($marker === 0xED && str_starts_with($head, 'Photoshop')) {
                $found['metadata'] = true;
            }

            if (fseek($file, $length - strlen($head), SEEK_CUR) !== 0) {
                return ['metadata' => true, 'animated' => false];
            }
        }
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function png($file): array
    {
        $found = ['metadata' => false, 'animated' => false];

        if (fread($file, 8) !== "\x89PNG\r\n\x1A\n") {
            return ['metadata' => true, 'animated' => false];
        }

        while (true) {
            $start = fread($file, 8);

            if (! is_string($start) || strlen($start) < 8) {
                return ['metadata' => true, 'animated' => false];
            }

            $length = unpack('N', substr($start, 0, 4))[1];
            $type = substr($start, 4);

            if ($type === 'IEND') {
                return $found;
            }

            $head = $length > 0 ? (string) fread($file, min($length, 40)) : '';

            if ($type === 'eXIf' || (in_array($type, ['iTXt', 'tEXt', 'zTXt'], true) && self::marked($head))) {
                $found['metadata'] = true;
            }

            if ($type === 'acTL') {
                $found['animated'] = true;
            }

            // The rest of the chunk and its four-byte check value.
            if (fseek($file, $length - strlen($head) + 4, SEEK_CUR) !== 0) {
                return ['metadata' => true, 'animated' => false];
            }
        }
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function webp($file): array
    {
        $found = ['metadata' => false, 'animated' => false];
        $start = (string) fread($file, 12);

        if (strlen($start) < 12 || ! str_starts_with($start, 'RIFF') || substr($start, 8) !== 'WEBP') {
            return ['metadata' => true, 'animated' => false];
        }

        while (true) {
            $chunk = fread($file, 8);

            if (! is_string($chunk) || strlen($chunk) < 8) {
                return $found;
            }

            $type = substr($chunk, 0, 4);
            $length = unpack('V', substr($chunk, 4))[1];

            if ($type === 'EXIF' || $type === 'XMP ') {
                $found['metadata'] = true;
            }

            if ($type === 'ANIM' || $type === 'ANMF') {
                $found['animated'] = true;
            }

            // Chunks are padded to an even length.
            if (fseek($file, $length + ($length % 2), SEEK_CUR) !== 0) {
                return ['metadata' => true, 'animated' => false];
            }
        }
    }

    /**
     * A GIF is not re-encoded, so it is only searched for the block that carries XMP.
     *
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function gif($file): array
    {
        $kept = '';

        while (! feof($file)) {
            $part = fread($file, 65536);

            if (! is_string($part)) {
                return ['metadata' => true, 'animated' => false];
            }

            if (str_contains($kept.$part, 'XMP DataXMP')) {
                return ['metadata' => true, 'animated' => false];
            }

            $kept = substr($part, -16);
        }

        return ['metadata' => false, 'animated' => false];
    }

    private static function marked(string $head): bool
    {
        foreach (self::XMP_MARKS as $mark) {
            if (str_starts_with($head, $mark)) {
                return true;
            }
        }

        return false;
    }
}
