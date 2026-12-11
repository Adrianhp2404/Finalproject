<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Regla única de contraseña para dueños y barberos (sin llamadas externas). */
final class PasswordRules
{
    public const MESSAGE_HINT = 'Mínimo 10 caracteres, con mayúsculas, minúsculas y números.';

    /** @return array<int, mixed> */
    public static function strong(): array
    {
        return ['required', 'string', 'max:72', Password::min(10)->letters()->mixedCase()->numbers()];
    }
}
