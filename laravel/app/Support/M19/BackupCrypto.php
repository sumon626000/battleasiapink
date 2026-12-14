<?php

namespace App\Support\M19;

use RuntimeException;

/**
 * Module 19 — streaming file encryption for backups (AES-256-GCM, 1 MiB chunks, key derived from APP_KEY via HKDF).
 * Format: "BAENC1\n" + 16-byte salt, then per chunk: 4-byte BE plaintext length + 12-byte IV + 16-byte tag + ciphertext.
 * A zero-length chunk marks the end (truncation is detected). AAD = chunk index + final flag (reordering is detected).
 */
class BackupCrypto
{
    private const MAGIC = "BAENC1\n";

    private const CHUNK = 1048576;

    public static function available(): bool
    {
        return function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true) && self::appKey() !== '';
    }

    public static function isEncrypted(string $path): bool
    {
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            return false;
        }
        $h = (string) fread($fh, strlen(self::MAGIC));
        fclose($fh);

        return $h === self::MAGIC;
    }

    public static function encryptFile(string $src, string $dst): void
    {
        $in = fopen($src, 'rb');
        $out = fopen($dst, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Cannot open files for encryption');
        }
        $salt = random_bytes(16);
        $key = self::key($salt);
        fwrite($out, self::MAGIC.$salt);
        $i = 0;
        while (! feof($in)) {
            $plain = (string) fread($in, self::CHUNK);
            if ($plain === '') {
                break;
            }
            self::writeChunk($out, $key, $i++, $plain, false);
        }
        self::writeChunk($out, $key, $i, '', true);
        fclose($in);
        fclose($out);
    }

    public static function decryptFile(string $src, string $dst): void
    {
        $in = fopen($src, 'rb');
        $out = fopen($dst, 'wb');
        if (! $in || ! $out) {
            throw new RuntimeException('Cannot open files for decryption');
        }
        if ((string) fread($in, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('Not an encrypted backup file');
        }
        $key = self::key((string) fread($in, 16));
        $i = 0;
        $ended = false;
        while (! feof($in)) {
            $hdr = (string) fread($in, 4);
            if ($hdr === '') {
                break;
            }
            $len = unpack('N', $hdr)[1];
            $iv = (string) fread($in, 12);
            $tag = (string) fread($in, 16);
            $final = $len === 0;
            $cipher = $final ? '' : self::readExact($in, $len);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, pack('NC', $i++, $final ? 1 : 0));
            if ($plain === false) {
                throw new RuntimeException('Decryption failed (wrong APP_KEY or corrupted file)');
            }
            if ($final) {
                $ended = true;
                break;
            }
            fwrite($out, $plain);
        }
        fclose($in);
        fclose($out);
        if (! $ended) {
            throw new RuntimeException('Encrypted file is truncated');
        }
    }

    private static function writeChunk($out, string $key, int $i, string $plain, bool $final): void
    {
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, pack('NC', $i, $final ? 1 : 0), 16);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed');
        }
        fwrite($out, pack('N', strlen($plain)).$iv.$tag.$cipher);
    }

    private static function readExact($fh, int $len): string
    {
        $buf = '';
        while (strlen($buf) < $len && ! feof($fh)) {
            $buf .= (string) fread($fh, $len - strlen($buf));
        }

        return $buf;
    }

    private static function key(string $salt): string
    {
        $raw = self::appKey();
        if ($raw === '') {
            throw new RuntimeException('APP_KEY is not set');
        }

        return hash_hkdf('sha256', $raw, 32, 'battleasia-backup-v1', $salt);
    }

    private static function appKey(): string
    {
        $k = (string) config('app.key');

        return str_starts_with($k, 'base64:') ? (string) base64_decode(substr($k, 7)) : $k;
    }
}
