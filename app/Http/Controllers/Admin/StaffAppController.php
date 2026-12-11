<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barbershop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * App instalable del barbero/dueño (PWA del panel), separada de la del cliente:
 * se abre directamente en el escáner y solo controla /admin/.
 */
class StaffAppController extends Controller
{
    public function manifest(Barbershop $barbershop): JsonResponse
    {
        $shop = $barbershop;
        $v = $shop->updated_at?->timestamp;
        $icon = fn (int $size, string $purpose) => [
            'src' => route('brand.icon', ['barbershop' => $shop, 'size' => $size, 'v' => $v], false),
            'sizes' => "{$size}x{$size}", 'type' => 'image/png', 'purpose' => $purpose,
        ];

        return response()->json([
            'id' => '/admin/?app='.$shop->slug,
            'name' => $shop->name.' · Barbero',
            'short_name' => 'Sellar',
            'description' => 'Escanea y sella las tarjetas de fidelidad de tus clientes.',
            'lang' => 'es',
            'dir' => 'ltr',
            'categories' => ['business', 'productivity'],
            'start_url' => route('admin.scanner', [], false),
            'scope' => '/admin/',
            'display' => 'standalone',
            'display_override' => ['standalone'],
            'orientation' => 'portrait',
            'background_color' => '#F4F1EC',
            'theme_color' => '#4A0F1A',
            'icons' => [$icon(192, 'any'), $icon(512, 'any'), $icon(512, 'maskable')],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=300'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function serviceWorker(): Response
    {
        return response(file_get_contents(resource_path('pwa/admin-sw.js')), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/admin/',
        ]);
    }
}
