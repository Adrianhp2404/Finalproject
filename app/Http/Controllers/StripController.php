<?php

namespace App\Http\Controllers;

use App\Models\LoyaltyPass;
use App\Services\Images\StripRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Imagen de sellos del pase (también es la hero image de Google Wallet).
 * La URL lleva ?v={version}, así que se puede cachear agresivamente.
 */
class StripController extends Controller
{
    public function __invoke(Request $request, LoyaltyPass $pass, StripRenderer $strips): Response
    {
        $scale = max(1, min(3, (int) $request->query('s', 2)));
        $png = $strips->png($pass->barbershop, $pass->stamps, $scale);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => '"'.sha1($png).'"',
        ]);
    }
}
