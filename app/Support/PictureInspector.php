<?php

declare(strict_types=1);

namespace App\Support;

/**
 * SEC-08: reads a picture file's own structure, without opening the picture, to say whether it carries anything
 * besides the picture itself (EXIF, XMP, IPTC, comments, text, unknown or trailing blocks: where GPS location and
 * other hidden details live) and whether it has more than one frame. Used to confirm a cleaned picture really is
 * clean before it is stored.
 *
 * It works from a list of what a clean file may contain, not a list of what is known to be bad: a block it does
 * not recognise, a file that ends early, and bytes after the end of the picture all count as carrying data.
 */
final class PictureInspector
{
    private const CARRIES_DATA = ['metadata' => true, 'animated' => false];

    /** PNG blocks that describe only how the pixels are drawn. */
    private const PNG_PICTURE_CHUNKS = ['IHDR', 'PLTE', 'IDAT', 'tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'sBIT', 'bKGD', 'pHYs', 'hIST'];

    private const PNG_ANIMATION_CHUNKS = ['acTL', 'fcTL', 'fdAT'];

    /** WebP blocks that describe only how the pixels are drawn. */
    private const WEBP_PICTURE_CHUNKS = ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ICCP'];

    /** The only application blocks a GIF may keep: they say how often a moving picture repeats. */
    private const GIF_LOOP_BLOCKS = ['NETSCAPE2.0', 'ANIMEXTS1.0'];

    /**
     * A file that cannot be read as its type counts as carrying data, so it is never passed as clean.
     *
     * @return array{metadata: bool, animated: bool}
     */
    public static function inspect(string $path, string $mime): array
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return self::CARRIES_DATA;
        }

        try {
            $size = (int) (fstat($file)['size'] ?? 0);

            return match ($mime) {
                'image/jpeg' => self::jpeg($file),
                'image/png' => self::png($file),
                'image/webp' => self::webp($file, $size),
                'image/gif' => self::gif($file),
                default => self::CARRIES_DATA,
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
            return self::CARRIES_DATA;
        }

        // The blocks before the picture data.
        while (true) {
            $start = fread($file, 4);

            if (! is_string($start) || strlen($start) < 4 || $start[0] !== "\xFF") {
                return self::CARRIES_DATA;
            }

            $verdict = self::jpegBlock($file, ord($start[1]), unpack('n', substr($start, 2))[1] - 2);

            if ($verdict === null) {
                return self::CARRIES_DATA;
            }

            $found['metadata'] = $found['metadata'] || $verdict;

            if (ord($start[1]) === 0xDA) {
                break;
            }
        }

        // The picture data itself. A picture saved in several passes has further blocks between the passes, so
        // those are read too, and nothing may follow the end-of-picture mark.
        $carry = '';

        while (true) {
            $position = ftell($file) - strlen($carry);
            $part = fread($file, 65536);

            if (! is_string($part) || ($part === '' && $carry === '')) {
                return self::CARRIES_DATA;
            }

            $data = $carry.$part;
            $carry = '';
            $offset = 0;

            while (($at = strpos($data, "\xFF", $offset)) !== false) {
                if ($at === strlen($data) - 1) {
                    if ($part === '') {
                        return self::CARRIES_DATA;
                    }

                    $carry = "\xFF";
                    break;
                }

                $marker = ord($data[$at + 1]);
                $offset = $at + 2;

                // A stuffed byte, a filler byte or a restart mark: still picture data.
                if ($marker === 0x00 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                    continue;
                }

                if ($marker === 0xFF) {
                    $offset = $at + 1;

                    continue;
                }

                if (fseek($file, $position + $at + 2) !== 0) {
                    return self::CARRIES_DATA;
                }

                if ($marker === 0xD9) {
                    // End of the picture: anything after it is not part of the picture.
                    return fread($file, 1) === '' ? $found : self::CARRIES_DATA;
                }

                $length = fread($file, 2);

                if (! is_string($length) || strlen($length) < 2) {
                    return self::CARRIES_DATA;
                }

                $verdict = self::jpegBlock($file, $marker, unpack('n', $length)[1] - 2);

                if ($verdict === null) {
                    return self::CARRIES_DATA;
                }

                $found['metadata'] = $found['metadata'] || $verdict;

                // Carry on reading from just after this block.
                continue 2;
            }

            if ($part === '') {
                // The file ended without an end-of-picture mark.
                return self::CARRIES_DATA;
            }
        }
    }

    /**
     * Reads past one JPEG block. True when it carries something besides the picture, false when it does not,
     * null when the file is broken.
     *
     * @param  resource  $file
     */
    private static function jpegBlock($file, int $marker, int $length): ?bool
    {
        if ($length < 0) {
            return null;
        }

        $head = $length > 0 ? (string) fread($file, min($length, 40)) : '';

        if (fseek($file, $length - strlen($head), SEEK_CUR) !== 0) {
            return null;
        }

        // Application blocks: only the plain JFIF header, a colour profile and Adobe's colour note are part of
        // the picture. EXIF and XMP (APP1), IPTC (APP13) and every other application block are not.
        if ($marker >= 0xE0 && $marker <= 0xEF) {
            return ! (
                ($marker === 0xE0 && (str_starts_with($head, "JFIF\0") || str_starts_with($head, "JFXX\0")))
                || ($marker === 0xE2 && str_starts_with($head, "ICC_PROFILE\0"))
                || ($marker === 0xEE && str_starts_with($head, 'Adobe'))
            );
        }

        // A comment: only the one line the picture library writes about itself is allowed.
        if ($marker === 0xFE) {
            return ! str_starts_with($head, 'CREATOR: gd-jpeg');
        }

        return false;
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function png($file): array
    {
        $found = ['metadata' => false, 'animated' => false];

        if (fread($file, 8) !== "\x89PNG\r\n\x1A\n") {
            return self::CARRIES_DATA;
        }

        while (true) {
            $start = fread($file, 8);

            if (! is_string($start) || strlen($start) < 8) {
                return self::CARRIES_DATA;
            }

            $length = unpack('N', substr($start, 0, 4))[1];
            $type = substr($start, 4);

            if (in_array($type, self::PNG_ANIMATION_CHUNKS, true)) {
                $found['animated'] = true;
            } elseif ($type !== 'IEND' && ! in_array($type, self::PNG_PICTURE_CHUNKS, true)) {
                // Text, EXIF, a date, or anything not known to be part of the picture.
                $found['metadata'] = true;
            }

            // The chunk and its four-byte check value must really be there.
            if (fseek($file, $length, SEEK_CUR) !== 0 || strlen((string) fread($file, 4)) < 4) {
                return self::CARRIES_DATA;
            }

            if ($type === 'IEND') {
                // Nothing may follow the end of the picture.
                return fread($file, 1) === '' ? $found : self::CARRIES_DATA;
            }
        }
    }

    /**
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function webp($file, int $size): array
    {
        $found = ['metadata' => false, 'animated' => false];
        $start = (string) fread($file, 12);

        if (strlen($start) < 12 || ! str_starts_with($start, 'RIFF') || substr($start, 8) !== 'WEBP') {
            return self::CARRIES_DATA;
        }

        // The size the file states for itself must be the size it is: no hidden tail, no missing end.
        $stated = unpack('V', substr($start, 4, 4))[1] + 8;

        if ($stated !== $size && $stated + 1 !== $size) {
            return self::CARRIES_DATA;
        }

        $position = 12;

        while ($position < $stated) {
            $chunk = fread($file, 8);

            if (! is_string($chunk) || strlen($chunk) < 8) {
                return self::CARRIES_DATA;
            }

            $type = substr($chunk, 0, 4);
            $length = unpack('V', substr($chunk, 4))[1];

            if ($type === 'ANIM' || $type === 'ANMF') {
                $found['animated'] = true;
            } elseif (! in_array($type, self::WEBP_PICTURE_CHUNKS, true)) {
                // EXIF, XMP, or anything not known to be part of the picture.
                $found['metadata'] = true;
            }

            // Chunks are padded to an even length, and must fit inside the file.
            $position += 8 + $length + ($length % 2);

            if ($position > $stated + 1 || fseek($file, $position) !== 0) {
                return self::CARRIES_DATA;
            }
        }

        return $found;
    }

    /**
     * A GIF is not re-encoded, so every block in it is read: a comment, a text block, an application block other
     * than the repeat count, a broken block or anything after the end all count as carrying data.
     *
     * @param  resource  $file
     * @return array{metadata: bool, animated: bool}
     */
    private static function gif($file): array
    {
        $header = (string) fread($file, 13);

        if (strlen($header) < 13 || ! in_array(substr($header, 0, 6), ['GIF87a', 'GIF89a'], true)) {
            return self::CARRIES_DATA;
        }

        if (! self::skipGifColours($file, ord($header[10]))) {
            return self::CARRIES_DATA;
        }

        $frames = 0;

        while (true) {
            $block = fread($file, 1);

            if (! is_string($block) || $block === '') {
                return self::CARRIES_DATA;
            }

            if ($block === ';') {
                // The end mark: nothing may follow it.
                return fread($file, 1) === ''
                    ? ['metadata' => false, 'animated' => $frames > 1]
                    : self::CARRIES_DATA;
            }

            if ($block === ',') {
                $descriptor = (string) fread($file, 9);

                // The frame's own colours, then one byte of settings, then the picture data.
                if (strlen($descriptor) < 9 || ! self::skipGifColours($file, ord($descriptor[8])) || fread($file, 1) === '' || self::gifData($file) === null) {
                    return self::CARRIES_DATA;
                }

                $frames++;

                continue;
            }

            if ($block !== '!') {
                return self::CARRIES_DATA;
            }

            $label = fread($file, 1);

            // Timing and transparency for the next frame: part of the picture.
            if ($label === "\xF9") {
                if (self::gifData($file) === null) {
                    return self::CARRIES_DATA;
                }

                continue;
            }

            if ($label === "\xFF") {
                $data = self::gifData($file, 11);

                if ($data === null || ! in_array($data, self::GIF_LOOP_BLOCKS, true)) {
                    return self::CARRIES_DATA;
                }

                continue;
            }

            // A comment, a text block, or anything else.
            return self::CARRIES_DATA;
        }
    }

    /**
     * @param  resource  $file
     */
    private static function skipGifColours($file, int $flags): bool
    {
        if (($flags & 0x80) === 0) {
            return true;
        }

        return fseek($file, 3 * (2 ** (($flags & 0x07) + 1)), SEEK_CUR) === 0;
    }

    /**
     * Reads past a run of GIF data blocks. Returns the first bytes of the run (up to $keep), or null when the file
     * ends before the run does.
     *
     * @param  resource  $file
     */
    private static function gifData($file, int $keep = 0): ?string
    {
        $kept = '';

        while (true) {
            $size = fread($file, 1);

            if (! is_string($size) || $size === '') {
                return null;
            }

            $length = ord($size);

            if ($length === 0) {
                return $kept;
            }

            $data = (string) fread($file, $length);

            if (strlen($data) < $length) {
                return null;
            }

            if (strlen($kept) < $keep) {
                $kept .= substr($data, 0, $keep - strlen($kept));
            }
        }
    }
}
