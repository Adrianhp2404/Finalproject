<?php

namespace Tests\Unit;

use App\Exceptions\InvalidPassTokenException;
use App\Services\PassTokenService;
use Tests\TestCase;

class PassTokenServiceTest extends TestCase
{
    private PassTokenService $tokens;

    private string $id = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        $this->tokens = new PassTokenService('base64:'.base64_encode(str_repeat('k', 32)));
    }

    public function test_dynamic_token_is_valid_in_current_and_previous_window(): void
    {
        $t = 1_800_000_000;
        $token = $this->tokens->dynamic($this->id, $t);

        $parsed = $this->tokens->parse($token, $t);
        $this->assertSame($this->id, $parsed['public_id']);
        $this->assertFalse($parsed['static']);

        $this->assertSame($parsed['window'], $this->tokens->parse($token, $t + 30)['window']);
    }

    public function test_dynamic_token_expires_after_two_windows(): void
    {
        $t = 1_800_000_000;
        $token = $this->tokens->dynamic($this->id, $t);

        $this->expectException(InvalidPassTokenException::class);
        $this->expectExceptionMessage('caducado');
        $this->tokens->parse($token, $t + 61);
    }

    public function test_future_window_is_rejected(): void
    {
        $t = 1_800_000_000;
        $this->expectException(InvalidPassTokenException::class);
        $this->tokens->parse($this->tokens->dynamic($this->id, $t + 300), $t);
    }

    public function test_tampered_tokens_are_rejected(): void
    {
        $token = $this->tokens->dynamic($this->id);
        [$p, $id, $w, $mac] = explode('.', $token);

        foreach ([
            "$p.ffffffffffffffffffffffffffffffff.$w.$mac", // otro pase con el mismo MAC
            "$p.$id.".($w + 1).".$mac",                      // otra ventana
            "$p.$id.$w.".strrev($mac),                        // MAC alterado
            "BP2.$id.$w.$mac",
            'cualquier cosa',
            "$p.$id.0.$mac",                                 // pasar dinámico por estático
        ] as $bad) {
            try {
                $this->tokens->parse($bad);
                $this->fail("Aceptó un token manipulado: $bad");
            } catch (InvalidPassTokenException $e) {
                $this->assertSame('invalid', $e->reason);
            }
        }
    }

    public function test_static_token_never_expires(): void
    {
        $parsed = $this->tokens->parse($this->tokens->static($this->id), time() + 10 * 365 * 86400);
        $this->assertTrue($parsed['static']);
    }

    public function test_tokens_depend_on_app_key(): void
    {
        $other = new PassTokenService('base64:'.base64_encode(str_repeat('x', 32)));
        $this->expectException(InvalidPassTokenException::class);
        $other->parse($this->tokens->static($this->id));
    }
}
