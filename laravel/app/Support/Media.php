<?php

namespace App\Support;

use RuntimeException;

/**
 * Generic, dependency-free image pipeline (GD; Imagick is NOT required). Built for Module 12 (covers) and meant to be
 * reused by Module 13 (performance & smart storage) for avatars, banners, products, etc.
 *
 *   $info = Media::inspect($tmpPath, ['formats' => ['jpeg','png','webp','gif'], 'max_bytes' => 5<<20,
 *                                      'min_width' => 800, 'min_height' => 200, 'max_width' => 6000, 'max_height' => 6000,
 *                                      'allow_animated' => true, 'max_frames' => 120, 'max_duration_ms' => 10000]);
 *   $out  = Media::encodeWebp($tmpPath, $dest, ['max_width' => 1920, 'max_height' => 1080, 'quality' => 82, 'target_bytes' => 250<<10]);
 *   $th   = Media::encodeWebp($tmpPath, $thumbDest, ['max_width' => 480, 'quality' => 75]);
 *   $gif  = Media::sanitizeGif($tmpPath, $dest);     // animated: rebuilt block-by-block, metadata/comments/trailing bytes dropped
 *
 * Rules enforced:
 * - The real content decides: magic bytes + finfo + getimagesize must all agree on an allowed raster format. The
 *   client filename / declared MIME are never trusted. SVG, HTML, PHP, archives, executables are rejected.
 * - Pixel limits are checked from the header BEFORE decoding (decompression-bomb guard).
 * - Static images are always re-encoded (WebP) => all metadata (EXIF/GPS/ICC/XMP) and any appended payload is gone.
 *   JPEG EXIF orientation is applied first so the picture is not rotated after stripping.
 * - Animated GIFs are parsed and rewritten keeping only image data, graphic-control and loop extensions.
 * - Writes are atomic (temp file + rename).
 *
 * Errors: RuntimeException with a user-safe message (MediaException semantics) — callers show getMessage().
 */
final class Media
{
    public const FORMATS = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];

    /** Validate a file and describe it. Throws RuntimeException with a user-facing message. */
    public static function inspect(string $path, array $rules = []): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('File could not be read');
        }
        $bytes = (int) filesize($path);
        if ($bytes <= 0) {
            throw new RuntimeException('File is empty');
        }
        $maxBytes = (int) ($rules['max_bytes'] ?? (5 << 20));
        if ($bytes > $maxBytes) {
            throw new RuntimeException('File is too large (max '.self::humanBytes($maxBytes).')');
        }

        $magic = self::sniff($path);
        if ($magic === null) {
            throw new RuntimeException('File content is not a supported image');
        }
        $allowed = array_map('strtolower', (array) ($rules['formats'] ?? array_keys(self::FORMATS)));
        if (in_array('jpg', $allowed, true)) {
            $allowed[] = 'jpeg';
        }
        if (! in_array($magic, $allowed, true)) {
            throw new RuntimeException('Image format '.strtoupper($magic).' is not allowed');
        }
        $finfoMime = function_exists('finfo_open') ? (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path) : self::FORMATS[$magic];
        if ($finfoMime !== self::FORMATS[$magic]) {
            throw new RuntimeException('File content does not match an image');
        }
        $size = @getimagesize($path);
        if (! is_array($size) || ($size['mime'] ?? '') !== self::FORMATS[$magic] || (int) $size[0] < 1 || (int) $size[1] < 1) {
            throw new RuntimeException('Image is corrupt or unreadable');
        }
        $w = (int) $size[0];
        $h = (int) $size[1];
        if (self::hasScriptPayload($path)) {
            throw new RuntimeException('File contains embedded code and was blocked');
        }

        $minW = (int) ($rules['min_width'] ?? 1);
        $minH = (int) ($rules['min_height'] ?? 1);
        $maxW = (int) ($rules['max_width'] ?? 8000);
        $maxH = (int) ($rules['max_height'] ?? 8000);
        if ($w < $minW || $h < $minH) {
            throw new RuntimeException("Image is too small ({$w}×{$h}); minimum is {$minW}×{$minH}");
        }
        if ($w > $maxW || $h > $maxH) {
            throw new RuntimeException("Image is too large ({$w}×{$h}); maximum is {$maxW}×{$maxH}");
        }
        $maxPixels = (int) ($rules['max_pixels'] ?? 40_000_000);
        if ($w * $h > $maxPixels) {
            throw new RuntimeException('Image has too many pixels');
        }

        $info = [
            'format' => $magic, 'mime' => self::FORMATS[$magic], 'width' => $w, 'height' => $h, 'bytes' => $bytes,
            'animated' => false, 'frames' => 1, 'duration_ms' => 0, 'sha256' => hash_file('sha256', $path),
        ];

        if ($magic === 'gif') {
            $gif = self::gifInfo($path);
            if ($gif === null) {
                throw new RuntimeException('GIF is corrupt or unreadable');
            }
            $info['frames'] = $gif['frames'];
            $info['duration_ms'] = $gif['duration_ms'];
            $info['animated'] = $gif['frames'] > 1;
        } elseif ($magic === 'webp' && self::webpAnimated($path)) {
            // Animated WebP cannot be decoded/validated with GD: refuse instead of serving it unprocessed.
            throw new RuntimeException('Animated WebP is not supported — upload an animated GIF instead');
        }

        if ($info['animated']) {
            if (! ($rules['allow_animated'] ?? false)) {
                throw new RuntimeException('Animated images are not allowed');
            }
            $maxFrames = (int) ($rules['max_frames'] ?? 120);
            if ($info['frames'] > $maxFrames) {
                throw new RuntimeException("Animation has too many frames ({$info['frames']}; max {$maxFrames})");
            }
            $maxDur = (int) ($rules['max_duration_ms'] ?? 10000);
            if ($info['duration_ms'] > $maxDur) {
                throw new RuntimeException('Animation is too long ('.round($info['duration_ms'] / 1000, 1).'s; max '.round($maxDur / 1000, 1).'s)');
            }
            $maxAnim = (int) ($rules['max_animated_bytes'] ?? $maxBytes);
            if ($bytes > $maxAnim) {
                throw new RuntimeException('Animated image is too large (max '.self::humanBytes($maxAnim).')');
            }
        }

        return $info;
    }

    /** Magic-byte format detection (jpeg|png|webp|gif) or null. */
    public static function sniff(string $path): ?string
    {
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return null;
        }
        $b = (string) fread($fh, 16);
        fclose($fh);
        if (strlen($b) >= 12 && substr($b, 0, 4) === 'RIFF' && substr($b, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (strncmp($b, "\xFF\xD8\xFF", 3) === 0) {
            return 'jpeg';
        }
        if (strncmp($b, "\x89PNG\r\n\x1A\n", 8) === 0) {
            return 'png';
        }
        if (strncmp($b, 'GIF87a', 6) === 0 || strncmp($b, 'GIF89a', 6) === 0) {
            return 'gif';
        }

        return null;
    }

    /** Polyglot guard: PHP / HTML script markers or executable headers anywhere in the file. */
    public static function hasScriptPayload(string $path): bool
    {
        $data = (string) @file_get_contents($path);
        if ($data === '') {
            return false;
        }
        // Only long markers: short ones (e.g. "#!/") occur by chance in compressed pixel data.
        if (strncmp($data, "\x7FELF", 4) === 0 || strncmp($data, 'MZ', 2) === 0) {
            return true;
        }
        foreach (['<?php', '<script', '<html', '<iframe'] as $needle) {
            if (stripos($data, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    public static function webpAnimated(string $path): bool
    {
        $head = (string) @file_get_contents($path, false, null, 0, 64);

        return str_contains($head, 'VP8X') && (ord($head[20] ?? "\0") & 0x02) === 0x02;
    }

    // ---------------------------------------------------------------- static encode

    /**
     * Decode (first frame for GIF), apply JPEG orientation, fit inside max_width×max_height (never upscale),
     * optional centre-crop to `aspect` (w/h), encode WebP. Steps quality down (min_quality) and then size down
     * until `target_bytes` is met (budget is a target, never a reason to fail).
     *
     * @return array{width:int,height:int,bytes:int,quality:int}
     */
    public static function encodeWebp(string $src, string $dest, array $opts = []): array
    {
        if (! function_exists('imagewebp')) {
            throw new RuntimeException('Image processing is not available on this server');
        }
        $img = self::load($src);
        if (! empty($opts['aspect'])) {
            $img = self::cropAspect($img, (float) $opts['aspect']);
        }
        $maxW = (int) ($opts['max_width'] ?? 1920);
        $maxH = (int) ($opts['max_height'] ?? 4000);
        $img = self::fit($img, $maxW, $maxH);
        $quality = max(30, min(100, (int) ($opts['quality'] ?? 82)));
        $minQ = max(30, min($quality, (int) ($opts['min_quality'] ?? 50)));
        $target = (int) ($opts['target_bytes'] ?? 0);

        $blob = self::webpBlob($img, $quality);
        $tries = 0;
        while ($target > 0 && strlen($blob) > $target && $tries < 12) {
            $tries++;
            if ($quality - 8 >= $minQ) {
                $quality -= 8;
            } elseif (imagesx($img) > 960) {
                $img = self::fit($img, (int) round(imagesx($img) * 0.85), 10000);
            } else {
                break;
            }
            $blob = self::webpBlob($img, $quality);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        self::writeAtomic($dest, $blob);

        return ['width' => $w, 'height' => $h, 'bytes' => strlen($blob), 'quality' => $quality];
    }

    /** Load any allowed raster into a true-colour GD image (GIF => first frame), JPEG orientation applied. */
    public static function load(string $src): \GdImage
    {
        $fmt = self::sniff($src);
        @ini_set('memory_limit', '512M');
        $img = match ($fmt) {
            'jpeg' => @imagecreatefromjpeg($src),
            'png' => @imagecreatefrompng($src),
            'webp' => @imagecreatefromwebp($src),
            'gif' => @imagecreatefromgif($src),
            default => false,
        };
        if (! $img instanceof \GdImage) {
            throw new RuntimeException('Image could not be decoded');
        }
        if (! imageistruecolor($img)) {
            imagepalettetotruecolor($img);
        }
        imagealphablending($img, false);
        imagesavealpha($img, true);
        if ($fmt === 'jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($src);
            $o = (int) ($exif['Orientation'] ?? 1);
            $img = match ($o) {
                2 => self::flip($img, IMG_FLIP_HORIZONTAL),
                3 => imagerotate($img, 180, 0) ?: $img,
                4 => self::flip($img, IMG_FLIP_VERTICAL),
                5 => self::flip(imagerotate($img, -90, 0) ?: $img, IMG_FLIP_HORIZONTAL),
                6 => imagerotate($img, -90, 0) ?: $img,
                7 => self::flip(imagerotate($img, 90, 0) ?: $img, IMG_FLIP_HORIZONTAL),
                8 => imagerotate($img, 90, 0) ?: $img,
                default => $img,
            };
        }

        return $img;
    }

    private static function flip(\GdImage $img, int $mode): \GdImage
    {
        imageflip($img, $mode);

        return $img;
    }

    public static function fit(\GdImage $img, int $maxW, int $maxH): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1.0, $maxW / max(1, $w), $maxH / max(1, $h));
        if ($scale >= 1.0) {
            return $img;
        }
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $dst;
    }

    public static function cropAspect(\GdImage $img, float $aspect): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if ($aspect <= 0 || abs($w / $h - $aspect) < 0.01) {
            return $img;
        }
        if ($w / $h > $aspect) {
            $cw = (int) round($h * $aspect);
            $ch = $h;
        } else {
            $cw = $w;
            $ch = (int) round($w / $aspect);
        }
        $dst = imagecreatetruecolor($cw, $ch);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopy($dst, $img, 0, 0, (int) (($w - $cw) / 2), (int) (($h - $ch) / 2), $cw, $ch);

        return $dst;
    }

    private static function webpBlob(\GdImage $img, int $quality): string
    {
        ob_start();
        imagewebp($img, null, $quality);

        return (string) ob_get_clean();
    }

    // ---------------------------------------------------------------- GIF

    /**
     * Parse a GIF without decoding pixels. Returns null when malformed.
     *
     * @return array{width:int,height:int,frames:int,duration_ms:int,loop:bool}|null
     */
    public static function gifInfo(string $path): ?array
    {
        $parsed = self::parseGif((string) @file_get_contents($path));

        return $parsed === null ? null : [
            'width' => $parsed['width'], 'height' => $parsed['height'], 'frames' => $parsed['frames'],
            'duration_ms' => $parsed['duration_ms'], 'loop' => $parsed['loop'],
        ];
    }

    /**
     * Rewrite a GIF keeping only: header, logical screen + global palette, NETSCAPE loop extension, graphic control
     * extensions, image descriptors + palettes + LZW data, trailer. Comments, XMP/ICC application blocks, plain-text
     * blocks and anything after the trailer are dropped (metadata strip for animations).
     *
     * @return array{width:int,height:int,frames:int,duration_ms:int,bytes:int}
     */
    public static function sanitizeGif(string $src, string $dest): array
    {
        $parsed = self::parseGif((string) @file_get_contents($src));
        if ($parsed === null) {
            throw new RuntimeException('GIF is corrupt or unreadable');
        }
        self::writeAtomic($dest, $parsed['clean']);

        return ['width' => $parsed['width'], 'height' => $parsed['height'], 'frames' => $parsed['frames'],
            'duration_ms' => $parsed['duration_ms'], 'bytes' => strlen($parsed['clean'])];
    }

    /** @return array{width:int,height:int,frames:int,duration_ms:int,loop:bool,clean:string,gct:string,images:array}|null */
    private static function parseGif(string $d): ?array
    {
        $len = strlen($d);
        if ($len < 14 || (substr($d, 0, 6) !== 'GIF89a' && substr($d, 0, 6) !== 'GIF87a')) {
            return null;
        }
        $w = ord($d[6]) | (ord($d[7]) << 8);
        $h = ord($d[8]) | (ord($d[9]) << 8);
        $packed = ord($d[10]);
        $p = 13;
        $gct = '';
        if ($packed & 0x80) {
            $size = 3 * (1 << (($packed & 7) + 1));
            if ($p + $size > $len) {
                return null;
            }
            $gct = substr($d, $p, $size);
            $p += $size;
        }
        $out = 'GIF89a'.substr($d, 6, 7).$gct;
        $frames = 0;
        $duration = 0;
        $loop = false;
        $images = [];
        $pendingGce = '';

        $readSub = function (int &$p) use ($d, $len): ?string {
            $buf = '';
            while (true) {
                if ($p >= $len) {
                    return null;
                }
                $n = ord($d[$p]);
                $p++;
                if ($n === 0) {
                    return $buf;
                }
                if ($p + $n > $len) {
                    return null;
                }
                $buf .= chr($n).substr($d, $p, $n);
                $p += $n;
            }
        };

        while ($p < $len) {
            $b = ord($d[$p]);
            if ($b === 0x3B) { // trailer
                $out .= "\x3B";
                break;
            }
            if ($b === 0x21) {
                if ($p + 2 > $len) {
                    return null;
                }
                $label = ord($d[$p + 1]);
                $p += 2;
                $start = $p;
                $body = $readSub($p);
                if ($body === null) {
                    return null;
                }
                if ($label === 0xF9) {
                    // GCE: [4][packed][delay lo][delay hi][transparent idx]
                    $pendingGce = "\x21\xF9".$body."\x00";
                    if (strlen($body) >= 5) {
                        $delay = ord($body[2]) | (ord($body[3]) << 8);
                        $duration += ($delay < 2 ? 10 : $delay) * 10;
                    }
                } elseif ($label === 0xFF) {
                    $app = substr($d, $start + 1, 11);
                    if (($app === 'NETSCAPE2.0' || $app === 'ANIMEXTS1.0') && ! $loop) {
                        $loop = true;
                        $out .= "\x21\xFF".$body."\x00";
                    } // other application blocks (XMP, ICC, …) dropped
                } // 0xFE comment, 0x01 plain text: dropped

                continue;
            }
            if ($b === 0x2C) {
                if ($p + 10 > $len) {
                    return null;
                }
                $desc = substr($d, $p, 10);
                $ip = ord($desc[9]);
                $p += 10;
                $lct = '';
                if ($ip & 0x80) {
                    $size = 3 * (1 << (($ip & 7) + 1));
                    if ($p + $size > $len) {
                        return null;
                    }
                    $lct = substr($d, $p, $size);
                    $p += $size;
                }
                if ($p >= $len) {
                    return null;
                }
                $minCode = $d[$p];
                $p++;
                $data = $readSub($p);
                if ($data === null) {
                    return null;
                }
                $frames++;
                $chunk = $pendingGce.$desc.$lct.$minCode.$data."\x00";
                $images[] = ['gce' => $pendingGce, 'desc' => $desc, 'lct' => $lct, 'min' => $minCode, 'data' => $data];
                $out .= $chunk;
                $pendingGce = '';

                continue;
            }

            return null; // unknown block => malformed / hostile
        }
        if ($frames === 0) {
            return null;
        }
        if (substr($out, -1) !== "\x3B") {
            $out .= "\x3B";
        }
        if ($frames === 1) {
            $duration = 0;
        }

        return ['width' => $w, 'height' => $h, 'frames' => $frames, 'duration_ms' => $duration, 'loop' => $loop,
            'clean' => $out, 'gct' => $gct, 'images' => $images];
    }

    /**
     * Build an animated GIF from single-frame GIF files (e.g. made with GD `imagegif`). Each frame keeps its own palette
     * as a local colour table. Used by demo seeders to generate licence-free animated covers.
     */
    public static function assembleGif(array $frameFiles, int $delayCs, string $dest, int $loops = 0): int
    {
        $out = '';
        foreach (array_values($frameFiles) as $i => $file) {
            $parsed = self::parseGif((string) file_get_contents($file));
            if ($parsed === null) {
                throw new RuntimeException('Bad frame '.$file);
            }
            if ($i === 0) {
                // header + logical screen without global palette
                $lsd = substr($parsed['clean'], 6, 7);
                $lsd[4] = chr(ord($lsd[4]) & 0x70); // clear GCT flag + size bits
                $out = 'GIF89a'.$lsd."\x21\xFF\x0BNETSCAPE2.0\x03\x01".chr($loops & 0xFF).chr(($loops >> 8) & 0xFF)."\x00";
            }
            $img = $parsed['images'][0];
            $gctBits = 0;
            $gct = $parsed['gct'];
            if ($img['lct'] === '' && $gct !== '') {
                $gctBits = (int) log(strlen($gct) / 3, 2) - 1;
            }
            $lct = $img['lct'] !== '' ? $img['lct'] : $gct;
            $desc = $img['desc'];
            if ($img['lct'] === '') {
                $desc[9] = chr((ord($desc[9]) & 0x40) | 0x80 | ($gctBits & 7));
            }
            $out .= "\x21\xF9\x04\x04".chr($delayCs & 0xFF).chr(($delayCs >> 8) & 0xFF)."\x00\x00";
            $out .= $desc.$lct.$img['min'].$img['data']."\x00";
        }
        $out .= "\x3B";
        self::writeAtomic($dest, $out);

        return strlen($out);
    }

    // ---------------------------------------------------------------- files

    public static function writeAtomic(string $dest, string $bytes): void
    {
        $dir = dirname($dest);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException('Storage is not writable');
        }
        $tmp = $dir.'/.tmp-'.bin2hex(random_bytes(6));
        if (@file_put_contents($tmp, $bytes) === false) {
            throw new RuntimeException('Storage is not writable');
        }
        if (! @rename($tmp, $dest)) {
            @unlink($tmp);
            throw new RuntimeException('Storage is not writable');
        }
    }

    public static function humanBytes(int $b): string
    {
        return $b >= 1048576 ? rtrim(rtrim(number_format($b / 1048576, 1), '0'), '.').' MB' : (int) round($b / 1024).' KB';
    }
}
