<?php

namespace Tests\Feature\BarberPass;

use App\Http\Controllers\OnboardingController;
use App\Models\Barbershop;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class CustomerLimitTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private int $ip = 1;

    private function signup(Barbershop $shop, string $phone, array $extra = [])
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.9.0.'.$this->ip++])->post("/b/{$shop->slug}", [
            'name' => 'Leo García', 'phone' => $phone, 'email' => "c{$phone}@example.com", 'password' => 'secreto123',
            'password_confirmation' => 'secreto123', 'consent' => '1',
        ] + $extra);
    }

    private function limited(int $max): Barbershop
    {
        $shop = $this->shop();
        $shop->max_customers = $max;
        $shop->save();

        return $shop;
    }

    public function test_zero_means_no_limit(): void
    {
        $shop = $this->limited(0);
        foreach (['600000001', '600000002', '600000003'] as $phone) {
            $this->signup($shop, $phone)->assertSessionHasNoErrors();
        }
        $this->assertSame(3, $shop->customers()->count());
        $this->assertFalse($shop->fresh()->isFull());
    }

    public function test_limit_blocks_the_next_signup_but_not_login(): void
    {
        $shop = $this->limited(2);
        $this->signup($shop, '600000001')->assertSessionHasNoErrors();
        $this->signup($shop, '600000002')->assertSessionHasNoErrors();

        $this->signup($shop, '600000003')->assertSessionHasErrors('limit');
        $this->assertSame(2, $shop->customers()->count());

        $this->get("/b/{$shop->slug}")->assertOk()
            ->assertSee(OnboardingController::FULL_MESSAGE)
            ->assertSee('Ver mi tarjeta')
            ->assertDontSee('Crear mi tarjeta');

        $pass = Customer::where('phone', '600000001')->first()->pass;
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.1.1'])
            ->post("/b/{$shop->slug}/entrar", ['phone' => '600000001', 'password' => 'secreto123'])
            ->assertRedirect(route('card.show', $pass));
    }

    public function test_referral_signups_respect_the_limit(): void
    {
        $shop = $this->limited(1);
        $friend = $this->passFor($shop);

        $this->signup($shop, '600000009', ['ref' => $friend->referral_code])->assertSessionHasErrors('limit');
        $this->assertSame(1, $shop->customers()->count());
    }

    public function test_deleting_a_customer_frees_a_slot(): void
    {
        $shop = $this->limited(1);
        $pass = $this->passFor($shop);
        $this->signup($shop, '600000001')->assertSessionHasErrors('limit');

        $this->actingAs($this->owner($shop))->delete(route('admin.customers.destroy', $pass->customer_id));
        auth()->logout();

        $this->signup($shop, '600000001')->assertSessionHasNoErrors();
        $this->assertSame(1, $shop->customers()->count());
    }

    public function test_lowering_limit_keeps_existing_customers(): void
    {
        $shop = $this->shop();
        $this->passFor($shop);
        $this->passFor($shop);
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)->put(route('platform.shops.update', $shop), ['name' => $shop->name, 'slug' => $shop->slug, 'max_customers' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $shop->fresh()->max_customers);
        $this->assertSame(2, $shop->customers()->count());
        $this->assertTrue($shop->fresh()->isFull());

        $this->actingAs($admin)->get(route('platform.shops.show', $shop))->assertSee('2 / 1');
    }

    public function test_platform_admin_validates_value(): void
    {
        $shop = $this->shop();
        $admin = User::factory()->create(['is_platform_admin' => true]);

        foreach ([-1, 1000001, 'abc', 2.5] as $bad) {
            $this->actingAs($admin)->put(route('platform.shops.update', $shop), ['name' => $shop->name, 'slug' => $shop->slug, 'max_customers' => $bad])
                ->assertSessionHasErrors('max_customers');
        }
        $this->assertSame(0, $shop->fresh()->max_customers);
    }

    public function test_owner_cannot_change_the_limit(): void
    {
        $shop = $this->limited(5);
        $owner = $this->owner($shop);

        $this->actingAs($owner)->put('/admin/diseno', [
            'name' => 'Marca', 'bg_color' => '#112233', 'fg_color' => '#ffffff', 'accent_color' => '#C8A165',
            'stamps_required' => 8, 'reward_text' => 'Premio', 'cooldown_hours' => 6, 'referral_bonus' => 1,
            'reminder_days' => 30, 'max_customers' => 0,
        ]);
        $this->actingAs($owner)->put(route('platform.shops.update', $shop), ['name' => 'X', 'slug' => $shop->slug, 'max_customers' => 0])->assertForbidden();

        $this->assertSame(5, $shop->fresh()->max_customers);
    }

    public function test_owner_sees_usage_banner_near_limit(): void
    {
        $shop = $this->limited(10);
        foreach (range(1, 9) as $i) {
            $this->passFor($shop);
        }
        $this->actingAs($this->owner($shop))->get('/admin')->assertOk()
            ->assertSee('Clientes: 9 / 10.')
            ->assertSee('cerca del máximo');
    }
}
