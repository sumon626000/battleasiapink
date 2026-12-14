<?php

namespace App\Support\M19;

use RuntimeException;

/**
 * Module 19 — minimal streaming tar.gz writer/reader (ustar + GNU long names), no shell, no Phar, constant memory.
 * Archives are readable by standard `tar -xzf`.
 */
class TarArchive
{
    /**
     * @param  array<string,string>  $roots  archive prefix => absolute dir
     * @param  string[]  $exclude  absolute paths (dirs) to skip
     * @return array{files:int,bytes:int}
     */
    public static function create(string $dst, array $roots, array $exclude = []): array
    {
        $gz = gzopen($dst, 'wb6');
        if (! $gz) {
            throw new RuntimeException('Cannot write '.basename($dst));
        }
        $exclude = array_filter(array_map(fn ($p) => realpath($p) ?: null, $exclude));
        $files = 0;
        $bytes = 0;
        foreach ($roots as $prefix => $dir) {
            $real = realpath($dir);
            if (! $real || ! is_dir($real)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(
                new \RecursiveCallbackFilterIterator(
                    new \RecursiveDirectoryIterator($real, \FilesystemIterator::SKIP_DOTS),
                    function (\SplFileInfo $f) use ($exclude) {
                        if ($f->isLink()) {
                            return false;
                        }
                        $p = $f->getPathname();
                        foreach ($exclude as $ex) {
                            if ($p === $ex || str_starts_with($p, $ex.DIRECTORY_SEPARATOR)) {
                                return false;
                            }
                        }

                        return true;
                    }
                ),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($it as $f) {
                /** @var \SplFileInfo $f */
                $rel = trim($prefix, '/').'/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($f->getPathname(), strlen($real) + 1));
                if ($f->isDir()) {
                    self::header($gz, $rel.'/', 0, $f->getMTime(), '5', 0755);
                    continue;
                }
                if (! $f->isFile() || ! $f->isReadable()) {
                    continue;
                }
                $size = (int) $f->getSize();
                self::header($gz, $rel, $size, $f->getMTime(), '0', 0644);
                $in = fopen($f->getPathname(), 'rb');
                $written = 0;
                while ($in && ! feof($in) && $written < $size) {
                    $chunk = (string) fread($in, min(1048576, $size - $written));
                    if ($chunk === '') {
                        break;
                    }
                    gzwrite($gz, $chunk);
                    $written += strlen($chunk);
                }
                if ($in) {
                    fclose($in);
                }
                if ($written < $size) { // file shrank while archiving: keep the archive consistent
                    gzwrite($gz, str_repeat("\0", $size - $written));
                }
                $pad = (512 - ($size % 512)) % 512;
                if ($pad) {
                    gzwrite($gz, str_repeat("\0", $pad));
                }
                $files++;
                $bytes += $size;
            }
        }
        gzwrite($gz, str_repeat("\0", 1024));
        gzclose($gz);

        return ['files' => $files, 'bytes' => $bytes];
    }

    /** Extract into $dstDir (created). Refuses absolute paths and "..". Returns files written. If $dryRun, only reads through (integrity test). */
    public static function extract(string $src, ?string $dstDir, bool $dryRun = false): int
    {
        $gz = gzopen($src, 'rb');
        if (! $gz) {
            throw new RuntimeException('Cannot read '.basename($src));
        }
        if (! $dryRun) {
            @mkdir((string) $dstDir, 0775, true);
            $dstDir = realpath((string) $dstDir);
            if (! $dstDir) {
                throw new RuntimeException('Target directory not available');
            }
        }
        $count = 0;
        $longName = null;
        while (true) {
            $h = self::readExact($gz, 512);
            if (strlen($h) < 512) {
                throw new RuntimeException('Archive is truncated');
            }
            if (trim($h, "\0") === '') {
                break; // end marker
            }
            $sum = octdec(trim(substr($h, 148, 8), " \0"));
            $calc = 0;
            for ($i = 0; $i < 512; $i++) {
                $calc += ($i >= 148 && $i < 156) ? 32 : ord($h[$i]);
            }
            if ($sum !== $calc) {
                throw new RuntimeException('Archive header checksum mismatch');
            }
            $name = rtrim(substr($h, 0, 100), "\0");
            $prefix = rtrim(substr($h, 345, 155), "\0");
            if ($prefix !== '' && substr($h, 257, 5) === 'ustar') {
                $name = $prefix.'/'.$name;
            }
            $size = (int) octdec(trim(substr($h, 124, 12), " \0"));
            $type = $h[156];
            $padded = (int) (ceil($size / 512) * 512);
            if ($type === 'L') {
                $longName = rtrim(self::readExact($gz, $padded), "\0");
                continue;
            }
            if ($longName !== null) {
                $name = $longName;
                $longName = null;
            }
            $safe = self::safeRel($name);
            if ($type === '5') {
                if (! $dryRun && $safe !== null) {
                    @mkdir($dstDir.'/'.$safe, 0775, true);
                }
                continue;
            }
            if ($type !== '0' && $type !== "\0") {
                self::skip($gz, $padded);
                continue;
            }
            $out = null;
            if (! $dryRun && $safe !== null) {
                @mkdir(dirname($dstDir.'/'.$safe), 0775, true);
                $out = fopen($dstDir.'/'.$safe, 'wb');
            }
            $left = $size;
            while ($left > 0) {
                $chunk = self::readExact($gz, min(1048576, $left));
                if ($chunk === '') {
                    throw new RuntimeException('Archive is truncated');
                }
                if ($out) {
                    fwrite($out, $chunk);
                }
                $left -= strlen($chunk);
            }
            if ($out) {
                fclose($out);
            }
            self::skip($gz, $padded - $size);
            $count++;
        }
        gzclose($gz);

        return $count;
    }

    private static function safeRel(string $name): ?string
    {
        $name = str_replace('\\', '/', $name);
        if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name)) {
            return null;
        }

        return trim($name, '/');
    }

    private static function header($gz, string $name, int $size, int $mtime, string $type, int $mode): void
    {
        if (strlen($name) > 100) {
            self::header($gz, '././@LongLink', strlen($name) + 1, 0, 'L', 0644);
            $data = $name."\0";
            gzwrite($gz, $data.str_repeat("\0", (512 - strlen($data) % 512) % 512));
            $name = substr($name, 0, 100);
        }
        $h = str_pad($name, 100, "\0")
            .str_pad(sprintf('%07o', $mode), 8, "\0")
            .str_pad(sprintf('%07o', 0), 8, "\0")
            .str_pad(sprintf('%07o', 0), 8, "\0")
            .str_pad(sprintf('%011o', $size), 12, "\0")
            .str_pad(sprintf('%011o', max(0, $mtime)), 12, "\0")
            .'        '
            .$type
            .str_repeat("\0", 100)
            ."ustar\0".'00'
            .str_pad('battleasia', 32, "\0")
            .str_pad('battleasia', 32, "\0")
            .str_repeat("\0", 8).str_repeat("\0", 8)
            .str_repeat("\0", 155);
        $h = str_pad($h, 512, "\0");
        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($h[$i]);
        }
        $h = substr_replace($h, str_pad(sprintf('%06o', $sum), 7, "\0")." ", 148, 8);
        gzwrite($gz, $h);
    }

    private static function readExact($gz, int $len): string
    {
        $buf = '';
        while (strlen($buf) < $len && ! gzeof($gz)) {
            $part = gzread($gz, $len - strlen($buf));
            if ($part === false || $part === '') {
                break;
            }
            $buf .= $part;
        }

        return $buf;
    }

    private static function skip($gz, int $n): void
    {
        while ($n > 0) {
            $part = self::readExact($gz, min(1048576, $n));
            if ($part === '') {
                return;
            }
            $n -= strlen($part);
        }
    }
}
