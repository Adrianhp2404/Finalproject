<?php

namespace App\Services\Images;

use GdImage;

/**
 * Primitivas vectoriales sencillas dibujadas con GD (sin fuentes externas).
 * Las coordenadas se expresan en un cuadro unidad [-1, 1] centrado en (cx, cy).
 */
final class Glyphs
{
    /** Tijeras abiertas, estilo icono de barbería. */
    public static function scissors(GdImage $img, float $cx, float $cy, float $size, int $color, int $hole): void
    {
        $p = fn (float $x, float $y) => [(int) round($cx + $x * $size), (int) round($cy + $y * $size)];

        // Hojas: polígonos afilados que se cruzan.
        foreach ([[-0.22, 0.30, 0.42, -0.95], [0.22, 0.30, -0.42, -0.95]] as [$x1, $y1, $x2, $y2]) {
            $dx = $x2 - $x1;
            $dy = $y2 - $y1;
            $len = sqrt($dx * $dx + $dy * $dy);
            $nx = -$dy / $len;
            $ny = $dx / $len;
            $wBase = 0.11;
            $wTip = 0.015;
            $points = array_merge(
                $p($x1 + $nx * $wBase, $y1 + $ny * $wBase),
                $p($x2 + $nx * $wTip, $y2 + $ny * $wTip),
                $p($x2 - $nx * $wTip, $y2 - $ny * $wTip),
                $p($x1 - $nx * $wBase, $y1 - $ny * $wBase),
            );
            imagefilledpolygon($img, $points, $color);
        }

        // Anillas de los mangos.
        foreach ([[-0.42, 0.58], [0.42, 0.58]] as [$hx, $hy]) {
            [$x, $y] = $p($hx, $hy);
            $outer = (int) round(0.62 * $size);
            $inner = (int) round(0.36 * $size);
            imagefilledellipse($img, $x, $y, $outer, $outer, $color);
            imagefilledellipse($img, $x, $y, $inner, $inner, $hole);
        }

        // Eje.
        [$x, $y] = $p(0, -0.02);
        $d = (int) round(0.16 * $size);
        imagefilledellipse($img, $x, $y, $d, $d, $hole);
    }

    /** Estrella de 5 puntas (casilla de premio). */
    public static function star(GdImage $img, float $cx, float $cy, float $size, int $color): void
    {
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $r = $i % 2 === 0 ? $size : $size * 0.45;
            $a = -M_PI / 2 + $i * M_PI / 5;
            $points[] = (int) round($cx + cos($a) * $r);
            $points[] = (int) round($cy + sin($a) * $r);
        }
        imagefilledpolygon($img, $points, $color);
    }

    /** Anillo (círculo sin relleno) con grosor. */
    public static function ring(GdImage $img, float $cx, float $cy, float $diameter, float $thickness, int $color, int $inside): void
    {
        imagefilledellipse($img, (int) $cx, (int) $cy, (int) $diameter, (int) $diameter, $color);
        $inner = (int) max(1, $diameter - 2 * $thickness);
        imagefilledellipse($img, (int) $cx, (int) $cy, $inner, $inner, $inside);
    }

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Mezcla dos colores hex (t = 0 → a, t = 1 → b). */
    public static function mix(string $a, string $b, float $t): array
    {
        $ca = self::rgb($a);
        $cb = self::rgb($b);

        return array_map(fn ($i) => (int) round($ca[$i] + ($cb[$i] - $ca[$i]) * $t), [0, 1, 2]);
    }

    /** Reduce una imagen sobremuestreada (antialiasing barato). */
    public static function downsample(GdImage $src, int $w, int $h): GdImage
    {
        $dst = imagecreatetruecolor($w, $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

        return $dst;
    }

    public static function toPng(GdImage $img): string
    {
        ob_start();
        imagepng($img, null, 9);

        return (string) ob_get_clean();
    }
}
