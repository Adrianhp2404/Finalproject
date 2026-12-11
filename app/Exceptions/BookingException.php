<?php

namespace App\Exceptions;

use RuntimeException;

/** Error de negocio al reservar: el mensaje está pensado para mostrarse tal cual al usuario. */
class BookingException extends RuntimeException
{
    public static function taken(): self
    {
        return new self('Ese hueco acaba de ocuparse o ya no está disponible. Elige otra hora.');
    }

    public static function tooMany(int $max): self
    {
        return new self("Ya tienes {$max} citas pendientes en esta barbería. Cancela alguna o espera a que pasen para reservar otra.");
    }

    public static function invalid(string $message): self
    {
        return new self($message);
    }
}
