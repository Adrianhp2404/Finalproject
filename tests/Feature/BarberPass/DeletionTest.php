<?php

namespace Tests\Feature\BarberPass;

use App\Models\Barbershop;
use App\Models\Customer;
use App\Models\LoyaltyPass;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class DeletionTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_owner_deletes_customer_with_pass_and_history(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop, 3);
        $owner = $this->owner($shop);
        Transaction::query()->insert(['pass_id' => $pass->id, 'barbershop_id' => $shop->id, 'type' => 'stamp', 'method' => 'manual', 'delta' => 1, 'staff_id' => $owner->id]);
        $this->assertGreaterThan(0, Transaction::where('pass_id', $pass->id)->count());

        $this->actingAs($owner)->delete(route('admin.customers.destroy', $pass->customer_id))
            ->assertRedirect(route('admin.customers.index'));

        $this->assertDatabaseMissing('customers', ['id' => $pass->customer_id]);
        $this->assertDatabaseMissing('passes', ['id' => $pass->id]);
        $this->assertSame(0, Transaction::where('pass_id', $pass->id)->count());
        // La tarjeta web del cliente borrado ya no existe.
        $this->get('/c/'.$pass->public_id)->assertNotFound();
    }

    public function test_barber_cannot_delete_customer(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);

        $this->actingAs($this->barber($shop))->delete(route('admin.customers.destroy', $pass->customer_id))->assertForbidden();
        $this->assertDatabaseHas('customers', ['id' => $pass->customer_id]);
    }

    public function test_owner_cannot_delete_customer_of_another_shop(): void
    {
        $mine = $this->shop();
        $other = $this->shop();
        $pass = $this->passFor($other);

        $this->actingAs($this->owner($mine))->delete(route('admin.customers.destroy', $pass->customer_id))->assertForbidden();
        $this->assertDatabaseHas('customers', ['id' => $pass->customer_id]);
    }

    public function test_delete_button_only_for_owner(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);

        $this->actingAs($this->owner($shop))->get(route('admin.customers.show', $pass->customer_id))->assertSee('Eliminar cliente');
        $this->actingAs($this->barber($shop))->get(route('admin.customers.show', $pass->customer_id))->assertDontSee('Eliminar cliente');
    }

    public function test_platform_admin_deletes_shop_only_with_typed_confirmation(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);
        $owner = $this->owner($shop);
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)->delete(route('platform.shops.destroy', $shop), ['confirm' => 'otra-cosa'])
            ->assertSessionHasErrors('confirm');
        $this->assertDatabaseHas('barbershops', ['id' => $shop->id]);

        $this->actingAs($admin)->delete(route('platform.shops.destroy', $shop), ['confirm' => $shop->slug])
            ->assertRedirect(route('platform.dashboard'));

        $this->assertDatabaseMissing('barbershops', ['id' => $shop->id]);
        $this->assertSame(0, Customer::where('barbershop_id', $shop->id)->count());
        $this->assertNull(LoyaltyPass::find($pass->id));
        $this->assertNull(User::find($owner->id));
        $this->assertNotNull(User::find($admin->id));
    }

    public function test_shop_owner_cannot_delete_shop(): void
    {
        $shop = $this->shop();

        $this->actingAs($this->owner($shop))->delete(route('platform.shops.destroy', $shop), ['confirm' => $shop->slug])->assertForbidden();
        $this->assertNotNull(Barbershop::find($shop->id));
    }

    public function test_card_explains_when_wallet_is_not_available(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);

        $this->asCardOwner($pass)->get('/c/'.$pass->public_id)
            ->assertOk()
            ->assertSee('todavía no están disponibles en esta barbería');
    }
}
