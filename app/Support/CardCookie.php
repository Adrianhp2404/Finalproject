<?php

namespace App\Support;

use App\Models\Barbershop;
use App\Models\LoyaltyPass;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Cookie httpOnly (cifrada y autenticada por EncryptCookies) que recuerda qué
 * tarjeta pertenece a este navegador, una por barbería.
 */
final class CardCookie
{
    public static function name(int $barbershopId): string
    {
        return 'bp_card_'.$barbershopId;
    }

    public static function make(LoyaltyPass $pass, Request $request): Cookie
    {
        return cookie(
            self::name($pass->barbershop_id),
            $pass->public_id,
            (int) config('barberpass.card_cookie_days') * 24 * 60,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            'lax',
        );
    }

    public static function publicId(Request $request, int $barbershopId): ?string
    {
        $value = $request->cookie(self::name($barbershopId));

        return is_string($value) && preg_match('/^[a-f0-9]{32}$/', $value) ? $value : null;
    }

    public static function owns(Request $request, LoyaltyPass $pass): bool
    {
        $id = self::publicId($request, $pass->barbershop_id);

        return $id !== null && hash_equals($pass->public_id, $id);
    }

    public static function passFor(Request $request, Barbershop $shop): ?LoyaltyPass
    {
        $id = self::publicId($request, $shop->id);

        return $id ? LoyaltyPass::where('barbershop_id', $shop->id)->where('public_id', $id)->first() : null;
    }
}
