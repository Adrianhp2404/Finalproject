<?php

namespace Tests\Feature\BarberPass;

use App\Models\Customer;
use App\Support\CardCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class CardLoginTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private function customerWithPassword(string $phone = '600112233', string $password = 'secreto123')
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);
        $pass->customer->update(['phone' => $phone, 'password' => $password]);

        return [$shop, $pass];
    }

    public function test_signup_stores_hashed_password(): void
    {
        $shop = $this->shop();
        $this->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertRedirect();

        $c = Customer::firstOrFail();
        $this->assertNotSame('secreto123', $c->password);
        $this->assertTrue(password_verify('secreto123', $c->password));
    }

    public function test_signup_requires_password_min_8_and_confirmation(): void
    {
        $shop = $this->shop();
        $this->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'corta', 'password_confirmation' => 'corta', 'consent' => '1'])->assertSessionHasErrors('password');
        $this->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'otra12345', 'consent' => '1'])->assertSessionHasErrors('password');
        $this->assertSame(0, Customer::count());
    }

    public function test_login_with_phone_and_password_opens_own_card(): void
    {
        [$shop, $pass] = $this->customerWithPassword();

        $this->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => 'secreto123'])
            ->assertRedirect(route('card.show', $pass))
            ->assertCookie(CardCookie::name($shop->id), $pass->public_id);
    }

    public function test_wrong_password_and_unknown_phone_give_same_generic_error(): void
    {
        [$shop] = $this->customerWithPassword();

        $a = $this->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => 'mala-clave']);
        $b = $this->post("/b/{$shop->slug}/entrar", ['phone' => '699999999', 'password' => 'mala-clave']);

        foreach ([$a, $b] as $r) {
            $r->assertSessionHasErrorsIn('login', ['phone' => 'Teléfono o contraseña incorrectos.']);
            $r->assertCookieMissing(CardCookie::name($shop->id));
        }
    }

    public function test_customer_without_password_cannot_log_in(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);
        $pass->customer->update(['phone' => '600112233', 'email' => 'cliente@example.com', 'password' => null]);

        $this->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => ''])->assertSessionHasErrorsIn('login', 'password');
        $this->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => 'loquesea1'])
            ->assertSessionHasErrorsIn('login', ['phone' => 'Teléfono o contraseña incorrectos.']);
    }

    public function test_phone_is_locked_after_five_failures(): void
    {
        [$shop, $pass] = $this->customerWithPassword();

        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$i}"])->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => 'mala-'.$i]);
        }
        // Ni con la contraseña buena mientras dure el bloqueo.
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => 'secreto123'])
            ->assertSessionHasErrorsIn('login', 'phone')
            ->assertCookieMissing(CardCookie::name($shop->id));

        $this->travel(2)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.2'])->post("/b/{$shop->slug}/entrar", ['phone' => '600112233', 'password' => 'secreto123'])
            ->assertRedirect(route('card.show', $pass));
    }

    public function test_login_is_scoped_to_its_barbershop(): void
    {
        [$shop] = $this->customerWithPassword();
        $other = $this->shop();

        $this->post("/b/{$other->slug}/entrar", ['phone' => '600112233', 'password' => 'secreto123'])
            ->assertSessionHasErrorsIn('login', 'phone')
            ->assertCookieMissing(CardCookie::name($other->id));
    }

    public function test_card_owner_sets_password_and_others_cannot(): void
    {
        $pass = $this->passFor($this->shop());
        $pass->customer->update(['password' => null]);

        $this->post(route('card.password', $pass), ['password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])->assertForbidden();

        $this->asCardOwner($pass)->post(route('card.password', $pass), ['password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])
            ->assertRedirect(route('card.show', $pass));
        $this->assertTrue(password_verify('nueva12345', $pass->customer->fresh()->password));
    }

    public function test_onboarding_shows_both_options_and_install_manifest(): void
    {
        $shop = $this->shop();
        $this->get("/b/{$shop->slug}")->assertOk()
            ->assertSee('Crear tarjeta nueva')->assertSee('Ver mi tarjeta')
            ->assertSee(route('onboarding.manifest', $shop), false)
            ->assertSee('data-install-app', false);

        $this->getJson(route('onboarding.manifest', $shop))->assertOk()
            ->assertJsonPath('display', 'standalone')
            ->assertJsonPath('icons.1.sizes', '512x512');
    }

    public function test_installed_app_jumps_to_own_card(): void
    {
        $pass = $this->passFor($this->shop());
        $this->asCardOwner($pass)->get("/b/{$pass->barbershop->slug}?app=1")->assertRedirect(route('card.show', $pass));
    }

    public function test_login_form_uses_phone_and_password_only(): void
    {
        $shop = $this->shop();
        $html = $this->get("/b/{$shop->slug}")->assertOk()->getContent();
        $start = strpos($html, 'action="'.route('card.login', $shop).'"');
        $form = substr($html, $start, strpos($html, '</form>', $start) - $start);
        $this->assertStringContainsString('Teléfono', $form);
        $this->assertStringContainsString('Contraseña', $form);
        $this->assertStringNotContainsString('name="email"', $form);
    }

    public function test_login_with_email_does_not_work(): void
    {
        [$shop] = $this->customerWithPassword();
        Customer::firstOrFail()->update(['email' => 'cliente@example.com']);

        $this->post("/b/{$shop->slug}/entrar", ['email' => 'cliente@example.com', 'password' => 'secreto123'])->assertSessionHasErrorsIn('login', 'phone');
        $this->post("/b/{$shop->slug}/entrar", ['phone' => 'cliente@example.com', 'password' => 'secreto123'])
            ->assertSessionHasErrorsIn('login', 'phone')->assertCookieMissing(CardCookie::name($shop->id));
    }

    public function test_card_shows_add_email_form_only_when_missing_and_saves_it(): void
    {
        [$shop, $pass] = $this->customerWithPassword();

        $this->asCardOwner($pass)->get(route('card.show', $pass))->assertSee('Añade tu correo para recibir tus citas y avisos');

        $this->asCardOwner($pass)->post(route('card.email', $pass), ['email' => 'Nuevo@Example.com'])
            ->assertRedirect(route('card.show', $pass))->assertSessionHas('status');
        $this->assertSame('nuevo@example.com', $pass->customer->fresh()->email);
        $this->asCardOwner($pass)->get(route('card.show', $pass))->assertDontSee('Añade tu correo');
    }

    public function test_add_email_validates_requires_ownership_and_hides_duplicates(): void
    {
        [$shop, $pass] = $this->customerWithPassword();
        $this->post(route('card.email', $pass), ['email' => 'x@example.com'])->assertForbidden();
        $other = $this->passFor($shop);
        $other->customer->update(['email' => 'ocupado@example.com']);

        $this->asCardOwner($pass)->post(route('card.email', $pass), ['email' => 'mal'])->assertSessionHasErrorsIn('email', ['email']);
        $this->asCardOwner($pass)->post(route('card.email', $pass), [])->assertSessionHasErrorsIn('email', ['email']);
        $this->asCardOwner($pass)->post(route('card.email', $pass), ['email' => 'ocupado@example.com'])
            ->assertSessionHasErrorsIn('email', ['email' => 'No hemos podido guardar este correo. Prueba con otro.']);
        $this->assertNull($pass->customer->fresh()->email);

    }

    public function test_add_email_is_throttled(): void
    {
        [, $pass] = $this->customerWithPassword();
        for ($i = 0; $i < 5; $i++) {
            $this->asCardOwner($pass)->post(route('card.email', $pass), ['email' => 'mal']);
        }
        $this->asCardOwner($pass)->post(route('card.email', $pass), ['email' => 'mal'])->assertStatus(429);
    }
}
