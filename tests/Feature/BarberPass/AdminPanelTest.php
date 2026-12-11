<?php

namespace Tests\Feature\BarberPass;

use App\Jobs\SyncGooglePass;
use App\Services\PassTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_dashboard_shows_metrics_and_completed_cards(): void
    {
        $shop = $this->shop(['stamps_required' => 4]);
        $full = $this->passFor($shop, 4);

        $this->actingAs($this->barber($shop))->get('/admin')
            ->assertOk()->assertSee('tarjeta(s) completa(s)')->assertSee($full->customer->name);
    }

    public function test_customers_are_isolated_between_barbershops(): void
    {
        $mine = $this->shop();
        $foreign = $this->passFor($this->shop());
        $user = $this->owner($mine);
        $this->passFor($mine)->customer->update(['name' => 'Cliente Propio']);

        $this->actingAs($user)->get('/admin/clientes')->assertOk()->assertSee('Cliente Propio')->assertDontSee($foreign->customer->name);
        $this->actingAs($user)->get("/admin/clientes/{$foreign->customer_id}")->assertForbidden();
        $this->actingAs($user)->post("/admin/tarjetas/{$foreign->public_id}/sumar", ['idempotency_key' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, $foreign->fresh()->stamps);
    }

    public function test_search_by_name_and_phone(): void
    {
        $shop = $this->shop();
        $user = $this->barber($shop);
        $this->passFor($shop)->customer->update(['name' => 'Marta Ruiz', 'phone' => '+34611223344']);
        $this->passFor($shop)->customer->update(['name' => 'Pedro Gil']);

        $this->actingAs($user)->get('/admin/clientes?q=marta')->assertSee('Marta Ruiz')->assertDontSee('Pedro Gil');
        $this->actingAs($user)->get('/admin/clientes?q=1122')->assertSee('Marta Ruiz')->assertDontSee('Pedro Gil');
    }

    public function test_manual_actions_from_customer_card(): void
    {
        $shop = $this->shop(['stamps_required' => 4]);
        $pass = $this->passFor($shop, 3);
        $this->actingAs($this->barber($shop));

        $this->get("/admin/clientes/{$pass->customer_id}")->assertOk()->assertSee('Historial');

        $key = (string) Str::uuid();
        $this->post("/admin/tarjetas/{$pass->public_id}/sumar", ['idempotency_key' => $key])->assertSessionHas('status');
        $this->post("/admin/tarjetas/{$pass->public_id}/sumar", ['idempotency_key' => $key]); // reenvío
        $this->assertSame(4, $pass->fresh()->stamps);

        $this->post("/admin/tarjetas/{$pass->public_id}/canjear", ['idempotency_key' => (string) Str::uuid()])->assertSessionHas('status');
        $this->assertSame(0, $pass->fresh()->stamps);
        $this->assertSame(1, $pass->fresh()->rewards_redeemed);

        $this->post("/admin/tarjetas/{$pass->public_id}/restar", ['idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('stamp');
    }

    public function test_barbers_cannot_access_owner_sections(): void
    {
        $shop = $this->shop();
        $barber = $this->barber($shop);

        foreach (['/admin/diseno', '/admin/promos', '/admin/equipo'] as $url) {
            $this->actingAs($barber)->get($url)->assertForbidden();
        }
        $this->actingAs($barber)->put('/admin/diseno', ['name' => 'Hack'])->assertForbidden();
    }

    public function test_owner_updates_branding_with_reencoded_logo(): void
    {
        Storage::fake('local');
        $shop = $this->shop();
        $this->passFor($shop);

        $response = $this->actingAs($this->owner($shop))->put('/admin/diseno', [
            'name' => 'Nueva Marca', 'bg_color' => '#112233', 'fg_color' => '#ffffff', 'accent_color' => '#C8A165',
            'stamps_required' => 8, 'reward_text' => 'Barba gratis', 'cooldown_hours' => 6, 'referral_bonus' => 2,
            'reminder_days' => 30, 'lat' => '40.1', 'lng' => '-3.2',
            'logo' => UploadedFile::fake()->image('logo.png', 400, 120),
        ]);

        $response->assertRedirect('/admin/diseno')->assertSessionHasNoErrors();
        $shop->refresh();
        $this->assertSame('Nueva Marca', $shop->name);
        $this->assertSame('#FFFFFF', $shop->fg_color);
        $this->assertSame(8, $shop->stamps_required);
        Storage::disk('local')->assertExists($shop->logo_path);
        $this->assertSame(2, $shop->passes()->first()->version, 'Los pases se invalidan para re-sincronizar');

        $this->get("/brand/{$shop->slug}/logo.png")->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_branding_rejects_invalid_values(): void
    {
        $shop = $this->shop();

        $this->actingAs($this->owner($shop))->put('/admin/diseno', [
            'name' => 'X', 'bg_color' => 'red', 'fg_color' => '#fff', 'accent_color' => '#000000',
            'stamps_required' => 20, 'reward_text' => 'X', 'cooldown_hours' => 1, 'referral_bonus' => 1, 'reminder_days' => 1,
            'maps_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors(['bg_color', 'fg_color', 'stamps_required', 'maps_url']);
    }

    public function test_branding_rejects_files_that_are_not_real_images(): void
    {
        Storage::fake('local');
        $shop = $this->shop();
        // Extensión .png pero contenido PHP: getimagesize() lo detecta aunque el MIME declarado mienta.
        $fake = UploadedFile::fake()->createWithContent('logo.png', '<?php echo "no soy una imagen";');

        $this->actingAs($this->owner($shop))->put('/admin/diseno', [
            'name' => 'X', 'bg_color' => '#000000', 'fg_color' => '#FFFFFF', 'accent_color' => '#C8A165',
            'stamps_required' => 10, 'reward_text' => 'X', 'cooldown_hours' => 1, 'referral_bonus' => 1, 'reminder_days' => 1,
            'logo' => $fake,
        ])->assertSessionHasErrors('logo');

        $this->assertNull($shop->fresh()->logo_path);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_promo_to_single_customer_updates_pass_message(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);

        $this->actingAs($this->owner($shop))->post('/admin/promos', [
            'target' => 'customer', 'customer_id' => $pass->customer_id, 'body' => '2x1 en barba este jueves',
        ])->assertSessionHas('status');

        $this->assertSame('2x1 en barba este jueves', $pass->fresh()->message);
        $this->get("/c/{$pass->public_id}")->assertSee('2x1 en barba este jueves');
    }

    public function test_promo_cannot_target_foreign_customer(): void
    {
        $shop = $this->shop();
        $foreign = $this->passFor($this->shop());

        $this->actingAs($this->owner($shop))->post('/admin/promos', [
            'target' => 'customer', 'customer_id' => $foreign->customer_id, 'body' => 'spam',
        ])->assertSessionHasErrors('customer_id');
        $this->assertNull($foreign->fresh()->message);
    }

    public function test_owner_manages_team(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->post('/admin/equipo', ['name' => 'Rafa', 'email' => 'rafa@example.com'])->assertSessionHas('status');
        $this->assertDatabaseHas('users', ['email' => 'rafa@example.com', 'barbershop_id' => $shop->id, 'role' => 'barber']);

        $this->actingAs($owner)->delete("/admin/equipo/{$owner->id}")->assertForbidden();
        $foreignUser = $this->barber($this->shop());
        $this->actingAs($owner)->delete("/admin/equipo/{$foreignUser->id}")->assertNotFound();
    }

    public function test_wallet_jobs_are_not_queued_without_credentials(): void
    {
        Queue::fake();
        $shop = $this->shop(['cooldown_hours' => 0]);
        $this->actingAs($this->barber($shop))
            ->postJson('/admin/escaner', ['token' => app(PassTokenService::class)->dynamic($this->passFor($shop)->public_id)])
            ->assertOk();
        Queue::assertNotPushed(SyncGooglePass::class);
    }
}
