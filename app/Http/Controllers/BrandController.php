<?php

namespace App\Http\Controllers;

use App\Models\Barbershop;
use App\Services\Images\BrandImages;
use Illuminate\Http\Response;

class BrandController extends Controller
{
    public function icon(Barbershop $barbershop, int $size, BrandImages $images): Response
    {
        abort_unless(in_array($size, [29, 58, 87, 180, 192, 512, 660], true), 404);

        return $this->png($images->icon($barbershop, $size));
    }

    public function logo(Barbershop $barbershop, BrandImages $images): Response
    {
        $png = $images->logo($barbershop);
        abort_if($png === null, 404);

        return $this->png($png);
    }

    private function png(string $png): Response
    {
        return response($png, 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }
}
