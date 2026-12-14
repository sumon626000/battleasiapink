<?php

namespace App\Support\M19;

use Throwable;

/**
 * Module 19 — validates an uploaded APK without any extension or shell: reads the ZIP central directory, checks for
 * AndroidManifest.xml + classes.dex, detects v1 (META-INF/*.RSA|DSA|EC) and v2+ ("APK Sig Block 42") signatures and parses
 * the binary AndroidManifest (AXML) for package, versionCode, versionName and minSdkVersion.
 *
 * inspect() returns ['ok'=>bool, 'errors'=>[], 'warnings'=>[], 'package'=>?, 'versionCode'=>?, 'versionName'=>?, 'minSdk'=>?,
 *   'signed'=>bool, 'signatureScheme'=>'v1|v2+|v1+v2+|none', 'entries'=>n, 'hasDex'=>bool].
 */
class ApkInspector
{
    private const ATTR_IDS = [0x0101021B => 'versionCode', 0x0101021C => 'versionName', 0x0101020C => 'minSdkVersion'];

    public static function inspect(string $path): array
    {
        $r = ['ok' => false, 'errors' => [], 'warnings' => [], 'package' => null, 'versionCode' => null, 'versionName' => null,
            'minSdk' => null, 'signed' => false, 'signatureScheme' => 'none', 'entries' => 0, 'hasDex' => false];
        $fh = @fopen($path, 'rb');
        if (! $fh) {
            $r['errors'][] = 'File could not be read';

            return $r;
        }
        try {
            $size = (int) filesize($path);
            if (fread($fh, 4) !== "PK\x03\x04") {
                $r['errors'][] = 'Not an APK: missing ZIP signature';

                return $r;
            }
            // End of central directory (max comment 64 KB)
            $tailLen = min($size, 65557);
            fseek($fh, $size - $tailLen);
            $tail = (string) fread($fh, $tailLen);
            $pos = strrpos($tail, "PK\x05\x06");
            if ($pos === false) {
                $r['errors'][] = 'Not an APK: ZIP directory not found (truncated upload?)';

                return $r;
            }
            $eocd = unpack('vdisk/vcdDisk/vdiskEntries/ventries/VcdSize/VcdOffset', substr($tail, $pos + 4, 16));
            $cdOffset = (int) $eocd['cdOffset'];
            $cdSize = (int) $eocd['cdSize'];
            if ($cdOffset <= 0 || $cdOffset + $cdSize > $size) {
                $r['errors'][] = 'Not an APK: corrupt ZIP directory';

                return $r;
            }
            // v2/v3 signing block sits right before the central directory
            $v2 = false;
            if ($cdOffset >= 32) {
                fseek($fh, $cdOffset - 16);
                $v2 = fread($fh, 16) === 'APK Sig Block 42';
            }
            fseek($fh, $cdOffset);
            $cd = (string) fread($fh, $cdSize);
            $entries = [];
            $o = 0;
            while ($o + 46 <= strlen($cd) && substr($cd, $o, 4) === "PK\x01\x02") {
                $h = unpack('vmethod/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen', substr($cd, $o + 10, 2).substr($cd, $o + 20, 8).substr($cd, $o + 28, 6));
                $localOffset = unpack('V', substr($cd, $o + 42, 4))[1];
                $name = substr($cd, $o + 46, $h['nameLen']);
                $entries[$name] = ['method' => $h['method'], 'comp' => $h['compSize'], 'size' => $h['uncompSize'], 'local' => $localOffset];
                $o += 46 + $h['nameLen'] + $h['extraLen'] + $h['commentLen'];
            }
            $r['entries'] = count($entries);
            if (! isset($entries['AndroidManifest.xml'])) {
                $r['errors'][] = 'Not an APK: AndroidManifest.xml is missing';

                return $r;
            }
            $r['hasDex'] = isset($entries['classes.dex']);
            if (! $r['hasDex']) {
                $r['errors'][] = 'Not an app APK: classes.dex is missing';
            }
            $v1 = false;
            foreach (array_keys($entries) as $n) {
                if (preg_match('#^META-INF/[^/]+\.(RSA|DSA|EC)$#i', $n)) {
                    $v1 = true;
                    break;
                }
            }
            $r['signed'] = $v1 || $v2;
            $r['signatureScheme'] = $v1 && $v2 ? 'v1+v2+' : ($v2 ? 'v2+' : ($v1 ? 'v1' : 'none'));

            $m = $entries['AndroidManifest.xml'];
            if ($m['size'] > 8 * 1048576) {
                $r['errors'][] = 'AndroidManifest.xml is unreasonably large';

                return $r;
            }
            fseek($fh, $m['local']);
            $lh = (string) fread($fh, 30);
            if (substr($lh, 0, 4) !== "PK\x03\x04") {
                $r['errors'][] = 'Corrupt ZIP entry for AndroidManifest.xml';

                return $r;
            }
            $l = unpack('vnameLen/vextraLen', substr($lh, 26, 4));
            fseek($fh, $m['local'] + 30 + $l['nameLen'] + $l['extraLen']);
            $raw = $m['comp'] > 0 ? (string) fread($fh, $m['comp']) : '';
            $xml = $m['method'] === 8 ? @gzinflate($raw) : ($m['method'] === 0 ? $raw : false);
            if ($xml === false || $xml === '') {
                $r['errors'][] = 'AndroidManifest.xml could not be decompressed';

                return $r;
            }
            $man = self::parseManifest($xml);
            if (! $man) {
                $r['errors'][] = 'AndroidManifest.xml is not a compiled Android manifest';

                return $r;
            }
            $r['package'] = $man['package'] ?? null;
            $r['versionCode'] = isset($man['versionCode']) ? (int) $man['versionCode'] : null;
            $r['versionName'] = $man['versionName'] ?? null;
            $r['minSdk'] = isset($man['minSdkVersion']) ? (int) $man['minSdkVersion'] : null;
            if (! $r['package']) {
                $r['warnings'][] = 'Package name not found in the manifest';
            }
            if ($r['versionCode'] === null) {
                $r['warnings'][] = 'versionCode not found in the manifest';
            }
        } catch (Throwable $e) {
            $r['errors'][] = 'APK could not be parsed';
        } finally {
            fclose($fh);
        }
        $r['ok'] = ! $r['errors'];

        return $r;
    }

    /** Minimal AXML reader: string pool + resource map + attributes of <manifest> and <uses-sdk>. */
    public static function parseManifest(string $b): ?array
    {
        if (strlen($b) < 8 || unpack('v', substr($b, 0, 2))[1] !== 0x0003) {
            return null;
        }
        $strings = [];
        $resIds = [];
        $out = [];
        $o = 8;
        $len = strlen($b);
        while ($o + 8 <= $len) {
            $ch = unpack('vtype/vhsize/Vsize', substr($b, $o, 8));
            if ($ch['size'] < 8 || $o + $ch['size'] > $len) {
                break;
            }
            if ($ch['type'] === 0x0001) {
                $strings = self::stringPool(substr($b, $o, $ch['size']));
            } elseif ($ch['type'] === 0x0180) {
                $n = intdiv($ch['size'] - 8, 4);
                $resIds = array_values(unpack('V'.$n, substr($b, $o + 8, $n * 4)) ?: []);
            } elseif ($ch['type'] === 0x0102) {
                $e = unpack('Vns/Vname/vattrStart/vattrSize/vattrCount', substr($b, $o + 16, 14));
                $tag = $strings[$e['name']] ?? '';
                if ($tag === 'manifest' || $tag === 'uses-sdk') {
                    $base = $o + 16 + $e['attrStart'];
                    for ($i = 0; $i < $e['attrCount']; $i++) {
                        $a = unpack('Vns/Vname/Vraw/vsize/Cres0/Ctype/Vdata', substr($b, $base + $i * $e['attrSize'], 20));
                        $name = $strings[$a['name']] ?? '';
                        if (isset($resIds[$a['name']], self::ATTR_IDS[$resIds[$a['name']]])) {
                            $name = self::ATTR_IDS[$resIds[$a['name']]];
                        }
                        if ($name === '') {
                            continue;
                        }
                        if ($a['type'] === 0x03) {
                            $val = $strings[$a['data']] ?? null;
                        } elseif ($a['raw'] !== 0xFFFFFFFF) {
                            $val = $strings[$a['raw']] ?? null;
                        } else {
                            $val = $a['data'];
                        }
                        if (in_array($name, ['package', 'versionCode', 'versionName', 'minSdkVersion'], true) && ! isset($out[$name])) {
                            $out[$name] = $val;
                        }
                    }
                    if ($tag === 'uses-sdk') {
                        break;
                    }
                }
            }
            $o += $ch['size'];
        }

        return $strings ? $out : null;
    }

    private static function stringPool(string $c): array
    {
        $h = unpack('vtype/vhsize/Vsize/Vcount/Vstyles/Vflags/VstrStart/VstyleStart', substr($c, 0, 28));
        $utf8 = ($h['flags'] & 0x100) !== 0;
        $count = min((int) $h['count'], 100000);
        $offsets = $count ? array_values(unpack('V'.$count, substr($c, $h['hsize'], $count * 4))) : [];
        $out = [];
        foreach ($offsets as $i => $off) {
            $p = $h['strStart'] + $off;
            if ($p >= strlen($c)) {
                $out[$i] = '';
                continue;
            }
            if ($utf8) {
                $p += (ord($c[$p]) & 0x80) ? 2 : 1;            // utf16 length
                $n = ord($c[$p]);
                if ($n & 0x80) {
                    $n = (($n & 0x7F) << 8) | ord($c[$p + 1]);
                    $p += 2;
                } else {
                    $p += 1;
                }
                $out[$i] = substr($c, $p, $n);
            } else {
                $n = unpack('v', substr($c, $p, 2))[1];
                $p += 2;
                if ($n & 0x8000) {
                    $n = (($n & 0x7FFF) << 16) | unpack('v', substr($c, $p, 2))[1];
                    $p += 2;
                }
                $out[$i] = (string) @mb_convert_encoding(substr($c, $p, $n * 2), 'UTF-8', 'UTF-16LE');
            }
        }

        return $out;
    }
}
