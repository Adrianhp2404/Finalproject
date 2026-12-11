<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidPassTokenException extends RuntimeException
{
    /** @param 'invalid'|'expired' $reason */
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason === 'expired' ? 'El código ha caducado.' : 'Código no válido.');
    }
}
