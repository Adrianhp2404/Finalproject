<?php

namespace Tests\Feature\BarberPass;

use App\Models\Barbershop;
use App\Models\User;
use App\Support\Invitations;
use App\Support\PublicUrl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class PlatformTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_platform_admin' => true]);
    }

    public function test_only_platform_admins_can_open_company_panel(): void
    {
        $shop = $this->shop();
        $this->get('/empresa')->assertRedirect('/login');
        $this->actingAs($this->owner($shop))->get('/empresa')->assertForbidden();
        $this->actingAs($this->admin())->get('/empresa')->assertOk()->assertSee($shop->name);
    }

    public function test_dashboard_redirect_depends_on_role(): void
    {
        $this->actingAs($this->admin())->get('/dashboard')->assertRedirect('/empresa');
        $this->actingAs($this->owner($this->shop()))->get('/dashboard')->assertRedirect('/admin');
    }

    public function test_admin_creates_shop_and_owner_activates_account_with_link(): void
    {
        $this->actingAs($this->admin())->post('/empresa/barberias', [
            'name' => 'Barbería El Puerto', 'owner_name' => 'Marta', 'owner_email' => 'Marta@Example.com',
        ])->assertRedirect();

        $shop = Barbershop::where('slug', 'barberia-el-puerto')->firstOrFail();
        $owner = User::where('email', 'marta@example.com')->firstOrFail();
        $this->assertTrue($owner->isOwner());
        $this->assertSame($shop->id, $owner->barbershop_id);
        $this->assertTrue($owner->hasPendingInvitation());

        $this->get("/empresa/barberias/{$shop->slug}")->assertOk()->assertSee('Pendiente de activar');
        auth()->logout();

        // Sin firma no vale.
        $this->get("/invitacion/{$owner->id}")->assertForbidden();

        $url = Invitations::url($owner);
        $this->get($url)->assertOk()->assertSee('Elige tu contraseña');
        $this->post($url, ['password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'NavajaBuena2026', 'password_confirmation' => 'NavajaBuena2026'])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($owner);
        $this->get('/admin')->assertOk();
        $this->assertFalse($owner->fresh()->hasPendingInvitation());

        // El enlace ya no sirve una segunda vez.
        auth()->logout();
        $this->get($url)->assertRedirect('/login');
        $this->post('/login', ['email' => 'marta@example.com', 'password' => 'NavajaBuena2026'])->assertRedirect('/dashboard');
    }

    public function test_pending_invitation_cannot_log_in_with_password(): void
    {
        $shop = $this->shop();
        $user = new User(['name' => 'X', 'email' => 'x@example.com']);
        $user->barbershop_id = $shop->id;
        $user->role = 'owner';
        Invitations::prepare($user);
        $user->save();

        $this->post('/login', ['email' => 'x@example.com', 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_suspended_shop_blocks_panel_and_onboarding_but_keeps_cards(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $pass = $this->passFor($shop);

        $this->actingAs($this->admin())->post("/empresa/barberias/{$shop->slug}/suspension")->assertRedirect();
        $this->assertTrue($shop->fresh()->isSuspended());

        $this->actingAs($owner)->get('/admin')->assertForbidden();
        auth()->logout();
        $this->get("/b/{$shop->slug}")->assertStatus(410);
        $this->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertStatus(410);
        $this->get("/c/{$pass->public_id}")->assertOk();

        $this->actingAs($this->admin())->post("/empresa/barberias/{$shop->slug}/suspension");
        $this->actingAs($owner->fresh())->get('/admin')->assertOk();
    }

    public function test_owner_invites_barber_with_access_link(): void
    {
        $shop = $this->shop();
        $this->actingAs($this->owner($shop))->post('/admin/equipo', ['name' => 'Rafa', 'email' => 'rafa@example.com']);

        $barber = User::where('email', 'rafa@example.com')->firstOrFail();
        $this->assertTrue($barber->hasPendingInvitation());
        $this->get('/admin/equipo')->assertSee('Copiar enlace');
    }

    public function test_create_admin_command_prints_access_link(): void
    {
        $this->artisan('barberpass:create-admin', ['email' => 'jefe@example.com'])
            ->expectsOutputToContain('/invitacion/')
            ->assertSuccessful();
        $this->assertTrue(User::where('email', 'jefe@example.com')->first()->isPlatformAdmin());
    }

    public function test_public_url_check(): void
    {
        config(['app.url' => 'https://barberpass.test']);
        $this->assertFalse(PublicUrl::check()['ok']);
        config(['app.url' => 'http://example.com']);
        $this->assertFalse(PublicUrl::check()['ok']);
        config(['app.url' => 'https://tarjetas.example.com']);
        $this->assertTrue(PublicUrl::check()['ok']);
    }
}
