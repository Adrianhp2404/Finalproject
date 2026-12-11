<?php

namespace Tests\Feature\BarberPass;

use App\Models\Barbershop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class CommandsAndSecurityTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_create_shop_command_creates_owner(): void
    {
        $this->artisan('barberpass:create-shop', ['slug' => 'la-navaja', 'name' => 'La Navaja', 'email' => 'Dueno@Example.com'])
            ->expectsOutputToContain('Barbería «La Navaja» creada')
            ->assertSuccessful();

        $shop = Barbershop::where('slug', 'la-navaja')->firstOrFail();
        $user = User::where('email', 'dueno@example.com')->firstOrFail();
        $this->assertSame($shop->id, $user->barbershop_id);
        $this->assertTrue($user->isOwner());

        $this->artisan('barberpass:create-shop', ['slug' => 'la-navaja', 'name' => 'X', 'email' => 'otro@example.com'])->assertFailed();
    }

    public function test_reminders_are_sent_once_to_inactive_customers(): void
    {
        $shop = $this->shop(['reminder_days' => 21]);
        $inactive = $this->passFor($shop, 3, ['last_stamp_at' => now()->subDays(30)]);
        $recent = $this->passFor($shop, 3, ['last_stamp_at' => now()->subDays(5)]);
        $off = $this->passFor($this->shop(['reminder_days' => 0]), 3, ['last_stamp_at' => now()->subDays(90)]);

        $this->artisan('barberpass:send-reminders')->expectsOutputToContain('Recordatorios enviados: 1')->assertSuccessful();

        $this->assertNotNull($inactive->fresh()->last_reminder_at);
        $this->assertStringContainsString('Te faltan 7 sellos', $inactive->fresh()->message);
        $this->assertNull($recent->fresh()->message);
        $this->assertNull($off->fresh()->message);

        $this->artisan('barberpass:send-reminders')->expectsOutputToContain('Recordatorios enviados: 0');
    }

    public function test_security_headers_are_present(): void
    {
        $shop = $this->shop();
        $res = $this->get("/b/{$shop->slug}");

        $res->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Permissions-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $res->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('camera=(self)', $res->headers->get('Permissions-Policy'));
    }

    public function test_public_registration_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_onboarding_is_rate_limited(): void
    {
        $shop = $this->shop();
        for ($i = 0; $i < 5; $i++) {
            $this->post("/b/{$shop->slug}", ['name' => 'Bot', 'contact' => '1']);
        }
        $this->post("/b/{$shop->slug}", ['name' => 'Bot', 'contact' => '1'])->assertStatus(429);
    }

    public function test_unknown_shop_and_malformed_pass_ids_are_404(): void
    {
        $this->get('/b/no-existe')->assertNotFound();
        $this->get('/c/'.str_repeat('z', 32))->assertNotFound();
        $this->get('/c/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_login_works_for_shop_owner(): void
    {
        $shop = $this->shop();
        $user = User::factory()->owner($shop)->create(['password' => Hash::make('secreto-largo-123')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'secreto-largo-123'])->assertRedirect('/dashboard');
        $this->get('/admin')->assertOk();
    }
}
