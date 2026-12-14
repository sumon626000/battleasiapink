<?php

namespace App\Support\M12;

use App\Support\Media;

/**
 * Module 12 — procedural, licence-free cover art (pure GD drawing: gradients, grids, shapes). Used by the demo seeder so
 * staging has a realistic catalog without any third-party assets. Deterministic per seed.
 */
final class CoverArt
{
    public const STYLES = ['slash', 'neon_grid', 'bokeh', 'hex', 'mountains', 'minimal', 'stars', 'waves', 'rays', 'chevrons', 'circuit', 'stripes'];

    /** @param array{0:string,1:string,2?:string} $palette hex colours */
    public static function draw(string $style, array $palette, int $seed, int $w = 1600, int $h = 400, float $phase = 0.0): \GdImage
    {
        mt_srand($seed);
        $img = imagecreatetruecolor($w, $h);
        imagealphablending($img, true);
        [$a, $b] = [self::rgb($palette[0]), self::rgb($palette[1])];
        $c = self::rgb($palette[2] ?? $palette[1]);
        $dark = in_array($style, ['neon_grid', 'stars', 'circuit'], true);
        if ($dark) {
            self::gradient($img, [12, 8, 34], [30, 14, 70], $w, $h);
        } else {
            self::gradient($img, $a, $b, $w, $h);
        }
        $ph = (int) round($phase * $w);
        switch ($style) {
            case 'slash':
                foreach ([[0.38, 0.46, 30], [0.58, 0.64, 22], [0.8, 0.86, 36]] as [$x1, $x2, $al]) {
                    $col = imagecolorallocatealpha($img, 255, 255, 255, 127 - $al);
                    $o = ($ph % $w);
                    imagefilledpolygon($img, [(int) ($x1 * $w) + $o - 200, $h, (int) ($x2 * $w) + $o - 200, $h, (int) ($x2 * $w) + $o, 0, (int) ($x1 * $w) + $o, 0], $col);
                }
                break;
            case 'neon_grid':
                $hor = (int) ($h * 0.45);
                $col = imagecolorallocatealpha($img, $a[0], $a[1], $a[2], 30);
                $col2 = imagecolorallocatealpha($img, $c[0], $c[1], $c[2], 20);
                for ($i = -20; $i <= 20; $i++) {
                    imageline($img, (int) ($w / 2 + $i * 30), $hor, (int) ($w / 2 + $i * 160), $h, $col);
                }
                for ($k = 0; $k < 12; $k++) {
                    $t = fmod($k / 12 + $phase, 1.0);
                    $y = (int) ($hor + ($h - $hor) * $t * $t);
                    imageline($img, 0, $y, $w, $y, $col);
                }
                imagesetthickness($img, 3);
                imageline($img, 0, $hor, $w, $hor, $col2);
                imagesetthickness($img, 1);
                $sun = imagecolorallocatealpha($img, $b[0], $b[1], $b[2], 25);
                imagefilledellipse($img, (int) ($w * 0.72), $hor, 260, 260, $sun);
                break;
            case 'bokeh':
                for ($i = 0; $i < 38; $i++) {
                    $r = mt_rand(30, 160);
                    $col = imagecolorallocatealpha($img, 255, 255, 255, mt_rand(95, 118));
                    imagefilledellipse($img, (mt_rand(0, $w) + $ph) % $w, mt_rand(0, $h), $r, $r, $col);
                }
                break;
            case 'hex':
                $col = imagecolorallocatealpha($img, 255, 255, 255, 100);
                $s = 34;
                for ($y = -1; $y < $h / ($s * 1.5) + 1; $y++) {
                    for ($x = -1; $x < $w / ($s * 1.73) + 1; $x++) {
                        $cx = (int) ($x * $s * 1.73 + ($y % 2) * $s * 0.865) + $ph % 60;
                        $cy = (int) ($y * $s * 1.5);
                        $pts = [];
                        for ($k = 0; $k < 6; $k++) {
                            $ang = deg2rad(60 * $k + 30);
                            $pts[] = (int) ($cx + $s * 0.92 * cos($ang));
                            $pts[] = (int) ($cy + $s * 0.92 * sin($ang));
                        }
                        imagepolygon($img, $pts, $col);
                        if (mt_rand(0, 9) === 0) {
                            imagefilledpolygon($img, $pts, imagecolorallocatealpha($img, $c[0], $c[1], $c[2], 80));
                        }
                    }
                }
                break;
            case 'mountains':
                foreach ([[0.35, 70, 0.55], [0.55, 45, 0.75], [0.75, 20, 0.95]] as $li => [$base, $alpha, $shade]) {
                    $col = imagecolorallocatealpha($img, (int) ($c[0] * $shade * 0.5), (int) ($c[1] * $shade * 0.5), (int) ($c[2] * $shade * 0.6), $alpha);
                    $pts = [0, $h];
                    $x = 0;
                    while ($x <= $w + 100) {
                        $pts[] = $x;
                        $pts[] = (int) ($h * $base + mt_rand(-60, 40) - ($li === 0 ? 40 : 0));
                        $x += mt_rand(90, 220);
                    }
                    $pts[] = $w;
                    $pts[] = $h;
                    imagefilledpolygon($img, $pts, $col);
                }
                $moon = imagecolorallocatealpha($img, 255, 250, 235, 40);
                imagefilledellipse($img, (int) ($w * 0.18) + $ph % 200, (int) ($h * 0.28), 90, 90, $moon);
                break;
            case 'minimal':
                $col = imagecolorallocatealpha($img, 255, 255, 255, 105);
                imagefilledrectangle($img, 0, (int) ($h * 0.62), $w, (int) ($h * 0.66), $col);
                $col2 = imagecolorallocatealpha($img, $c[0], $c[1], $c[2], 60);
                imagefilledellipse($img, (int) ($w * 0.82), (int) ($h * 0.4), 180, 180, $col2);
                break;
            case 'stars':
                for ($i = 0; $i < 420; $i++) {
                    $v = mt_rand(150, 255);
                    $tw = (int) (60 + 60 * sin($phase * 6.28 + $i));
                    $col = imagecolorallocatealpha($img, $v, $v, 255, max(0, min(126, $tw)));
                    $r = mt_rand(1, 3);
                    imagefilledellipse($img, mt_rand(0, $w), mt_rand(0, $h), $r, $r, $col);
                }
                $neb = imagecolorallocatealpha($img, $a[0], $a[1], $a[2], 100);
                for ($i = 0; $i < 6; $i++) {
                    imagefilledellipse($img, mt_rand(0, $w), mt_rand(0, $h), mt_rand(300, 600), mt_rand(120, 260), $neb);
                }
                break;
            case 'waves':
                for ($band = 0; $band < 6; $band++) {
                    $col = imagecolorallocatealpha($img, 255, 255, 255, 110 - $band * 4);
                    $pts = [0, $h];
                    for ($x = 0; $x <= $w; $x += 20) {
                        $pts[] = $x;
                        $pts[] = (int) ($h * (0.35 + $band * 0.1) + 26 * sin(($x / $w) * 6.28 * (1 + $band * 0.3) + $phase * 6.28 + $band));
                    }
                    $pts[] = $w;
                    $pts[] = $h;
                    imagefilledpolygon($img, $pts, $col);
                }
                break;
            case 'rays':
                $cx = (int) ($w * 0.5);
                $cy = (int) ($h * 1.1);
                for ($k = 0; $k < 24; $k++) {
                    $a1 = deg2rad(180 + $k * 7.5 + $phase * 15);
                    $a2 = $a1 + deg2rad(3.5);
                    $col = imagecolorallocatealpha($img, 255, 236, 170, 100);
                    imagefilledpolygon($img, [$cx, $cy, (int) ($cx + 2000 * cos($a1)), (int) ($cy + 2000 * sin($a1)), (int) ($cx + 2000 * cos($a2)), (int) ($cy + 2000 * sin($a2))], $col);
                }
                $gold = imagecolorallocatealpha($img, 255, 196, 40, 30);
                imagefilledpolygon($img, [$cx - 60, (int) ($h * 0.3), $cx + 60, (int) ($h * 0.3), $cx + 40, (int) ($h * 0.62), $cx - 40, (int) ($h * 0.62)], $gold);
                imagefilledrectangle($img, $cx - 12, (int) ($h * 0.62), $cx + 12, (int) ($h * 0.75), $gold);
                imagefilledrectangle($img, $cx - 50, (int) ($h * 0.75), $cx + 50, (int) ($h * 0.8), $gold);
                break;
            case 'chevrons':
                imagesetthickness($img, 18);
                for ($k = 0; $k < 9; $k++) {
                    $col = imagecolorallocatealpha($img, 255, 255, 255, 70 + $k * 6);
                    $x = (int) ($w * 0.12 + $k * 150 + $ph % 150);
                    imageline($img, $x, (int) ($h * 0.2), $x + 90, (int) ($h * 0.5), $col);
                    imageline($img, $x + 90, (int) ($h * 0.5), $x, (int) ($h * 0.8), $col);
                }
                imagesetthickness($img, 1);
                break;
            case 'circuit':
                $col = imagecolorallocatealpha($img, $a[0], $a[1], $a[2], 35);
                $dot = imagecolorallocatealpha($img, $c[0], $c[1], $c[2], 10);
                imagesetthickness($img, 2);
                for ($i = 0; $i < 60; $i++) {
                    $x = mt_rand(0, $w);
                    $y = mt_rand(0, $h);
                    $len = mt_rand(60, 260);
                    $x2 = $x + $len;
                    $y2 = $y + (mt_rand(0, 1) ? 0 : mt_rand(-60, 60));
                    imageline($img, $x, $y, (int) (($x + $x2) / 2), $y, $col);
                    imageline($img, (int) (($x + $x2) / 2), $y, $x2, $y2, $col);
                    $p = fmod($phase + $i / 60, 1.0);
                    imagefilledellipse($img, (int) ($x + ($x2 - $x) * $p), (int) ($y + ($y2 - $y) * max(0, $p * 2 - 1)), 9, 9, $dot);
                    imagefilledellipse($img, $x2, $y2, 7, 7, $dot);
                }
                imagesetthickness($img, 1);
                break;
            case 'stripes':
            default:
                for ($k = -10; $k < 40; $k++) {
                    $col = imagecolorallocatealpha($img, 255, 255, 255, $k % 2 ? 112 : 120);
                    $x = $k * 70 + $ph % 140;
                    imagefilledpolygon($img, [$x, 0, $x + 35, 0, $x + 35 - 220, $h, $x - 220, $h], $col);
                }
                break;
        }
        // soft bottom shade (text readability over the lower area is handled in CSS as well)
        for ($y = (int) ($h * 0.7); $y < $h; $y++) {
            $al = (int) (127 - 40 * (($y - $h * 0.7) / ($h * 0.3)));
            imageline($img, 0, $y, $w, $y, imagecolorallocatealpha($img, 10, 4, 30, max(0, min(127, $al))));
        }

        return $img;
    }

    private static function gradient(\GdImage $img, array $a, array $b, int $w, int $h): void
    {
        // diagonal-ish: vertical lines with colour by x, plus slight vertical darkening
        for ($x = 0; $x < $w; $x++) {
            $t = $x / max(1, $w - 1);
            $col = imagecolorallocate($img, (int) ($a[0] + ($b[0] - $a[0]) * $t), (int) ($a[1] + ($b[1] - $a[1]) * $t), (int) ($a[2] + ($b[2] - $a[2]) * $t));
            imageline($img, $x, 0, $x, $h, $col);
        }
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Write a static PNG source image (then run it through the real pipeline). */
    public static function png(string $style, array $palette, int $seed, string $dest): void
    {
        $img = self::draw($style, $palette, $seed);
        imagepng($img, $dest, 1);
    }

    /** Write an animated GIF source (frames at 800×200, palette-reduced) through Media::assembleGif. */
    public static function gif(string $style, array $palette, int $seed, string $dest, int $frames = 10, int $delayCs = 9): void
    {
        $tmp = [];
        for ($i = 0; $i < $frames; $i++) {
            $img = self::draw($style, $palette, $seed, 800, 200, $i / $frames);
            imagetruecolortopalette($img, true, 96);
            $f = $dest.'.f'.$i.'.gif';
            imagegif($img, $f);
            $tmp[] = $f;
        }
        Media::assembleGif($tmp, $delayCs, $dest);
        foreach ($tmp as $f) {
            @unlink($f);
        }
    }
}
