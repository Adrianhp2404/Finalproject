<?php

namespace Tests\Feature\BarberPass;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

/** App instalable del barbero y sesiones seguras del panel. */
class StaffAppTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_manifest_is_linked_only_in_the_staff_panel(): void
    {
        $shop = $this->shop();
        $barber = $this->barber($shop);

        $this->actingAs($barber)->get('/admin/escaner')->assertOk()
            ->assertSee(route('admin.app.manifest', $shop), false)
            ->assertSee('bp-app-tabbar', false)
            ->assertSee('Instala la app para sellar');

        $this->get("/b/{$shop->slug}")->assertDontSee('/admin/app/', false)->assertDontSee('bp-app-tabbar', false);

        // Público (sin sesión): Chrome y el servidor de WebAPK lo descargan sin cookies.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get(route('admin.app.manifest', $shop))->assertOk()
            ->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('start_url', '/admin/escaner')
            ->assertJsonPath('scope', '/admin/')
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('icons.2.purpose', 'maskable')
            ->assertJsonPath('icons.1.sizes', '512x512');

        $this->get(route('brand.icon', ['barbershop' => $shop, 'size' => 512]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('brand.icon', ['barbershop' => $shop, 'size' => 192]))->assertOk();
    }

    public function test_scanner_and_manifest_require_login(): void
    {
        $this->get('/admin/escaner')->assertRedirect('/login');
    }

    public function test_service_worker_never_caches(): void
    {
        $js = $this->get('/admin/sw.js')->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertHeader('Service-Worker-Allowed', '/admin/')
            ->getContent();

        $this->assertStringNotContainsString('caches.', $js);
        $this->assertStringContainsString("mode !== 'navigate'", $js);
    }

    public function test_login_remembers_device_by_default(): void
    {
        $this->get('/login')->assertSee('Mantener sesión iniciada en este móvil')->assertSee('name="remember" checked', false);

        $user = $this->barber($this->shop());
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => 'on']);
        $response->assertRedirect();
        $this->assertNotEmpty(collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
    }

    public function test_removed_member_loses_access_immediately(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $barber = $this->barber($shop);

        $this->actingAs($barber)->get('/admin/escaner')->assertOk();
        $this->actingAs($owner)->delete("/admin/equipo/{$barber->id}")->assertRedirect();

        $this->assertNull(User::find($barber->id));
        $this->app['auth']->forgetGuards();
        $this->get('/admin/escaner')->assertRedirect('/login');
    }

    public function test_logout_other_devices_requires_password_and_rehashes(): void
    {
        $user = $this->owner($this->shop());
        $old = $user->password;

        $this->actingAs($user)->post('/profile/cerrar-sesiones', ['password' => 'mala'])->assertSessionHasErrorsIn('logoutOthers', 'password');
        $this->assertSame($old, $user->fresh()->password);

        $this->actingAs($user)->post('/profile/cerrar-sesiones', ['password' => 'password'])->assertRedirect('/profile');
        $this->assertNotSame($old, $user->fresh()->password, 'El hash nuevo invalida las sesiones de los demás dispositivos');
        $this->assertTrue(password_verify('password', $user->fresh()->password));
    }

    public function test_sensitive_actions_ask_for_password_when_session_is_old(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $pass = $this->passFor($shop);

        // Sesión recordada sin contraseña reciente.
        $this->be($owner);
        $this->from(route('admin.customers.show', $pass->customer_id))
            ->delete(route('admin.customers.destroy', $pass->customer_id))
            ->assertRedirect(route('password.confirm'));
        $this->assertNotNull($pass->fresh());

        $this->post('/confirm-password', ['password' => 'password'])
            ->assertRedirect(route('admin.customers.show', $pass->customer_id));
        $this->delete(route('admin.customers.destroy', $pass->customer_id))->assertRedirect();
        $this->assertNull($pass->fresh());
    }
}
