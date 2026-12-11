<?php

namespace App\Exceptions;

use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Error de negocio al sellar/canjear. `code` es estable para la API JSON.
 */
class StampException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly ?CarbonInterface $retryAt = null,
    ) {
        parent::__construct($message);
    }

    public static function cardFull(): self
    {
        return new self('card_full', 'La tarjeta ya está completa: canjea el premio antes de sumar sellos.');
    }

    public static function cooldown(CarbonInterface $retryAt): self
    {
        return new self('cooldown', 'Este cliente ya recibió un sello hace poco.', $retryAt);
    }

    public static function notComplete(): self
    {
        return new self('not_complete', 'La tarjeta todavía no está completa.');
    }

    public static function empty(): self
    {
        return new self('empty', 'La tarjeta no tiene sellos que quitar.');
    }

    public function toArray(): array
    {
        return array_filter([
            'status' => 'error',
            'code' => $this->errorCode,
            'message' => $this->getMessage(),
            'retry_at' => $this->retryAt?->toIso8601String(),
        ]);
    }
}
