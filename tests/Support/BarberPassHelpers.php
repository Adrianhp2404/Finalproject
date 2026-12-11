<?php

namespace Tests\Support;

use App\Models\Barbershop;
use App\Models\Customer;
use App\Models\LoyaltyPass;
use App\Models\User;
use App\Support\CardCookie;

trait BarberPassHelpers
{
    /**
     * Inicia sesión como si acabara de escribir la contraseña (las acciones delicadas
     * la piden si hace tiempo). Para probar ese aviso, usa $this->be($user).
     */
    public function actingAs($user, $guard = null)
    {
        $this->withSession(['auth.password_confirmed_at' => time()]);

        return $this->be($user, $guard);
    }

    protected function shop(array $attrs = []): Barbershop
    {
        return Barbershop::factory()->create($attrs);
    }

    protected function passFor(Barbershop $shop, int $stamps = 0, array $attrs = []): LoyaltyPass
    {
        $customer = Customer::factory()->for($shop)->create();

        return LoyaltyPass::factory()->for($customer)->stamps($stamps)->create(['barbershop_id' => $shop->id] + $attrs)->load('barbershop', 'customer');
    }

    protected function owner(Barbershop $shop): User
    {
        return User::factory()->owner($shop)->create();
    }

    protected function barber(Barbershop $shop): User
    {
        return User::factory()->barber($shop)->create();
    }

    /** Simula el navegador del cliente dueño de la tarjeta. */
    protected function asCardOwner(LoyaltyPass $pass): static
    {
        return $this->withCredentials()->withCookie(CardCookie::name($pass->barbershop_id), $pass->public_id);
    }
}
