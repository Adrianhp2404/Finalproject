<?php

namespace Tests\Feature\BarberPass;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

/** El 419 de Laravel lo convierte el proxy de IONOS en un 502: se redirige con aviso. */
class ExpiredSessionTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_expired_csrf_token_redirects_back_with_notice(): void
    {
        $shop = $this->shop();
        // En tests Laravel no comprueba el CSRF: se simula el fallo con una ruta de prueba.
        Route::middleware('web')->post('/_test/caducada', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->from("/b/{$shop->slug}")
            ->post('/_test/caducada', ['phone' => '600112233', 'password' => 'x'])
            ->assertRedirect("/b/{$shop->slug}")
            ->assertSessionHasErrors('session')
            ->assertSessionMissing('_old_input.password');

        $this->from("/b/{$shop->slug}")->followingRedirects()
            ->post('/_test/caducada', ['phone' => '600112233', 'password' => 'x'])
            ->assertOk()
            ->assertSee('La página había caducado');
    }
}
