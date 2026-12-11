<?php

namespace App\Services\Images;

use App\Models\Barbershop;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Logos e iconos de cada barbería: validación + re-codificación de subidas
 * (elimina metadatos y cualquier contenido no-imagen) y redimensionado.
 */
class BrandImages
{
    private const MAX_SOURCE_PIXELS = 4096;

    /**
     * Valida con getimagesize, re-codifica a PNG y guarda en el disco privado.
     *
     * @throws ValidationException
     */
    public function store(UploadedFile $file, Barbershop $shop, string $kind): string
    {
        $info = @getimagesize($file->getRealPath());
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw ValidationException::withMessages([$kind => 'El archivo no es una imagen PNG o JPG válida.']);
        }
        if ($info[0] > self::MAX_SOURCE_PIXELS || $info[1] > self::MAX_SOURCE_PIXELS || $info[0] < 16 || $info[1] < 16) {
            throw ValidationException::withMessages([$kind => 'Dimensiones no válidas (entre 16 y 4096 px).']);
        }

        $src = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if ($src === false) {
            throw ValidationException::withMessages([$kind => 'No se pudo procesar la imagen.']);
        }
        imagesavealpha($src, true);

        $path = sprintf('brands/%d/%s-%s.png', $shop->id, $kind, bin2hex(random_bytes(6)));
        Storage::disk('local')->put($path, Glyphs::toPng($src));

        return $path;
    }

    /** Icono cuadrado (PWA, Apple icon, Google programLogo). */
    public function icon(Barbershop $shop, int $size): string
    {
        $size = max(16, min(1024, $size));

        return $this->cached($shop, "icon:$size", function () use ($shop, $size) {
            if ($shop->icon_path && Storage::disk('local')->exists($shop->icon_path)) {
                return $this->fit($shop->icon_path, $size, $size, true);
            }

            return $this->fallbackIcon($shop, $size);
        });
    }

    /** Logo horizontal (máx. w x h, conserva proporción) o null si no hay. */
    public function logo(Barbershop $shop, int $w = 320, int $h = 100): ?string
    {
        if (! $shop->logo_path || ! Storage::disk('local')->exists($shop->logo_path)) {
            return null;
        }

        return $this->cached($shop, "logo:{$w}x{$h}", fn () => $this->fit($shop->logo_path, $w, $h, false));
    }

    private function cached(Barbershop $shop, string $variant, callable $render): string
    {
        $key = sprintf('brand:%d:%d:%s', $shop->id, $shop->updated_at?->timestamp ?? 0, $variant);

        return base64_decode(Cache::remember($key, now()->addDays(7), fn () => base64_encode($render())));
    }

    private function fit(string $path, int $maxW, int $maxH, bool $square): string
    {
        $src = imagecreatefromstring(Storage::disk('local')->get($path));
        $sw = imagesx($src);
        $sh = imagesy($src);
        $ratio = min($maxW / $sw, $maxH / $sh);
        $w = max(1, (int) round($sw * $ratio));
        $h = max(1, (int) round($sh * $ratio));

        $dst = imagecreatetruecolor($square ? $maxW : $w, $square ? $maxH : $h);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagealphablending($dst, true);
        $dx = $square ? intdiv($maxW - $w, 2) : 0;
        $dy = $square ? intdiv($maxH - $h, 2) : 0;
        imagecopyresampled($dst, $src, $dx, $dy, 0, 0, $w, $h, $sw, $sh);

        return Glyphs::toPng($dst);
    }

    private function fallbackIcon(Barbershop $shop, int $size): string
    {
        $big = $size * 2;
        $img = imagecreatetruecolor($big, $big);
        $bg = imagecolorallocate($img, ...Glyphs::rgb($shop->bg_color));
        $accent = imagecolorallocate($img, ...Glyphs::rgb($shop->accent_color));
        imagefilledrectangle($img, 0, 0, $big, $big, $bg);
        Glyphs::scissors($img, $big / 2, $big / 2, $big * 0.36, $accent, $bg);

        return Glyphs::toPng(Glyphs::downsample($img, $size, $size));
    }
}
