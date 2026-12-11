<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Nombre de persona o negocio: letras (con tildes), espacios, apóstrofos, guiones y puntos. Sin dígitos ni símbolos. */
class PersonName implements ValidationRule
{
    public const PATTERN = '/^[\pL\pM][\pL\pM\s\'’.\-]*$/u';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match(self::PATTERN, $value)) {
            $fail('El nombre solo puede llevar letras, espacios, apóstrofos y guiones.');
        }
    }
}
