<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Enlaces de acceso para dueños y barberos: el invitado elige su contraseña.
 * El enlace caduca en 7 días y deja de valer en cuanto se usa.
 */
final class Invitations
{
    public const DAYS = 7;

    /** Prepara un usuario invitado (contraseña aleatoria que nadie conoce). */
    public static function prepare(User $user): void
    {
        $user->password = Str::password(40);
        $user->invited_at = now();
    }

    public static function url(User $user): string
    {
        return URL::temporarySignedRoute('invitation.show', now()->addDays(self::DAYS), ['user' => $user->id]);
    }

    public static function mailto(User $user, string $shopName): string
    {
        $subject = rawurlencode("Acceso a tu panel de {$shopName}");
        $body = rawurlencode("Hola {$user->name},\n\nEste es tu enlace para entrar al panel de tarjetas de fidelidad de {$shopName} y elegir tu contraseña (caduca en ".self::DAYS." días):\n\n".self::url($user)."\n\nDespués podrás entrar siempre en ".route('login').' con tu email.');

        return "mailto:{$user->email}?subject={$subject}&body={$body}";
    }
}
