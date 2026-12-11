<?php

namespace Tests\Feature\BarberPass;

use App\Models\User;
use App\Services\PassTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class ScannerTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private function tokens(): PassTokenService
    {
        return app(PassTokenService::class);
    }

    public function test_guests_and_users_without_shop_cannot_scan(): void
    {
        $this->postJson('/admin/escaner', ['token' => 'x'])->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/admin/escaner', ['token' => 'x'])->assertForbidden();
    }

    public function test_dynamic_qr_stamps_once_per_window(): void
    {
        $shop = $this->shop(['cooldown_hours' => 0]);
        $pass = $this->passFor($shop);
        $token = $this->tokens()->dynamic($pass->public_id);
        $this->actingAs($this->barber($shop));

        $this->postJson('/admin/escaner', ['token' => $token])
            ->assertOk()->assertJson(['status' => 'stamped', 'stamps' => 1, 'replayed' => false]);
        $this->postJson('/admin/escaner', ['token' => $token])
            ->assertOk()->assertJson(['status' => 'stamped', 'stamps' => 1, 'replayed' => true]);

        $this->assertSame(1, $pass->fresh()->stamps);
    }

    public function test_expired_and_invalid_tokens_are_rejected(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);
        $this->actingAs($this->barber($shop));

        $old = $this->tokens()->dynamic($pass->public_id, time() - 120);
        $this->postJson('/admin/escaner', ['token' => $old])->assertStatus(422)->assertJson(['code' => 'expired_token']);
        $this->postJson('/admin/escaner', ['token' => 'BP1.'.$pass->public_id.'.123.forged'])->assertStatus(422)->assertJson(['code' => 'invalid_token']);
        $this->assertSame(0, $pass->fresh()->stamps);
    }

    public function test_static_wallet_qr_requires_confirmation(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);
        $token = $this->tokens()->static($pass->public_id);
        $this->actingAs($this->barber($shop));

        $this->postJson('/admin/escaner', ['token' => $token])
            ->assertOk()->assertJson(['status' => 'needs_confirmation', 'customer' => $pass->customer->name]);
        $this->assertSame(0, $pass->fresh()->stamps);

        $this->postJson('/admin/escaner', ['token' => $token, 'confirm' => true])->assertUnprocessable(); // falta idempotency_key

        $key = (string) Str::uuid();
        $this->postJson('/admin/escaner', ['token' => $token, 'confirm' => true, 'idempotency_key' => $key])
            ->assertOk()->assertJson(['status' => 'stamped', 'stamps' => 1]);
        $this->assertSame(1, $pass->fresh()->stamps);
    }

    public function test_cooldown_and_full_card_errors(): void
    {
        $shop = $this->shop(['stamps_required' => 4, 'cooldown_hours' => 12]);
        $this->actingAs($this->barber($shop));

        $recent = $this->passFor($shop, 1, ['last_stamp_at' => now()->subHour()]);
        $this->postJson('/admin/escaner', ['token' => $this->tokens()->dynamic($recent->public_id)])
            ->assertStatus(409)->assertJson(['code' => 'cooldown'])->assertJsonStructure(['retry_at']);

        $full = $this->passFor($shop, 4);
        $this->postJson('/admin/escaner', ['token' => $this->tokens()->dynamic($full->public_id)])
            ->assertStatus(409)->assertJson(['code' => 'card_full', 'complete' => true]);
    }

    public function test_cannot_stamp_card_from_another_barbershop(): void
    {
        $mine = $this->shop();
        $foreign = $this->passFor($this->shop());

        $this->actingAs($this->owner($mine))
            ->postJson('/admin/escaner', ['token' => $this->tokens()->dynamic($foreign->public_id)])
            ->assertForbidden()->assertJson(['code' => 'other_shop']);
        $this->assertSame(0, $foreign->fresh()->stamps);
    }
}
