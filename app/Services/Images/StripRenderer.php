<?php

namespace App\Services\Images;

use App\Models\Barbershop;
use Illuminate\Support\Facades\Cache;

/**
 * Genera la imagen "strip" del pase con los sellos llenos/vacíos.
 * Tamaños Apple storeCard: 375x123 (@1x), 750x246 (@2x), 1125x369 (@3x).
 */
class StripRenderer
{
    public const WIDTH = 375;

    public const HEIGHT = 123;

    private const SUPERSAMPLE = 2;

    public function png(Barbershop $shop, int $stamps, int $scale = 2): string
    {
        $scale = max(1, min(3, $scale));
        $stamps = max(0, min($stamps, $shop->stamps_required));
        $key = sprintf('strip:%d:%d:%d:%d', $shop->id, $shop->updated_at?->timestamp ?? 0, $stamps, $scale);

        return base64_decode(Cache::remember($key, now()->addDays(7), fn () => base64_encode($this->render($shop, $stamps, $scale))));
    }

    private function render(Barbershop $shop, int $stamps, int $scale): string
    {
        $ss = self::SUPERSAMPLE;
        $w = self::WIDTH * $scale * $ss;
        $h = self::HEIGHT * $scale * $ss;
        $img = imagecreatetruecolor($w, $h);

        $bg = imagecolorallocate($img, ...Glyphs::mix($shop->bg_color, $shop->fg_color, 0.06));
        $accent = imagecolorallocate($img, ...Glyphs::rgb($shop->accent_color));
        $fg = imagecolorallocate($img, ...Glyphs::rgb($shop->fg_color));
        $faded = imagecolorallocate($img, ...Glyphs::mix($shop->bg_color, $shop->fg_color, 0.35));
        $dark = imagecolorallocate($img, ...Glyphs::rgb($shop->bg_color));
        imagefilledrectangle($img, 0, 0, $w, $h, $bg);

        $n = $shop->stamps_required;
        $rows = $n <= 6 ? 1 : 2;
        $perRow = (int) ceil($n / $rows);
        $padX = $w * 0.05;
        $padY = $h * 0.1;
        $cellW = ($w - 2 * $padX) / $perRow;
        $cellH = ($h - 2 * $padY) / $rows;
        $d = min($cellW, $cellH) * 0.82;

        for ($i = 0; $i < $n; $i++) {
            $row = intdiv($i, $perRow);
            $col = $i % $perRow;
            $inRow = $row === $rows - 1 ? $n - $perRow * ($rows - 1) : $perRow;
            $offset = ($perRow - $inRow) * $cellW / 2; // centra la última fila
            $cx = $padX + $offset + $cellW * ($col + 0.5);
            $cy = $padY + $cellH * ($row + 0.5);
            $isReward = $i === $n - 1;
            $filled = $i < $stamps;

            if ($filled) {
                imagefilledellipse($img, (int) $cx, (int) $cy, (int) $d, (int) $d, $accent);
                $isReward
                    ? Glyphs::star($img, $cx, $cy, $d * 0.32, $dark)
                    : Glyphs::scissors($img, $cx, $cy, $d * 0.3, $dark, $accent);
            } else {
                $ringColor = $isReward ? $accent : $faded;
                Glyphs::ring($img, $cx, $cy, $d, $d * 0.06, $ringColor, $bg);
                $isReward
                    ? Glyphs::star($img, $cx, $cy, $d * 0.3, $accent)
                    : Glyphs::scissors($img, $cx, $cy, $d * 0.26, $faded, $bg);
            }
        }

        $out = Glyphs::downsample($img, self::WIDTH * $scale, self::HEIGHT * $scale);

        return Glyphs::toPng($out);
    }
}
