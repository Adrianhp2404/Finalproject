<?php

namespace App\Support;

/** Limpieza de texto libre antes de validar: sin caracteres de control (salvo salto de línea) y sin espacios sobrantes. */
final class Clean
{
    public static function text(mixed $value, bool $multiline = false): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $value = preg_replace($multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u', '', $value) ?? '';
        if ($multiline) {
            $value = str_replace("\r", '', $value);
        }

        return trim($value);
    }

    public static function email(mixed $value): mixed
    {
        return is_string($value) ? mb_strtolower(trim($value)) : $value;
    }
}
