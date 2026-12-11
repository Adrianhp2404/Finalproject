<?php

namespace Tests\Feature\BarberPass;

use App\Http\Controllers\CardController;
use App\Models\Customer;
use App\Models\LoyaltyPass;
use App\Services\Stamps\StampService;
use App\Support\CardCookie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_form_is_shown(): void
    {
        $shop = $this->shop(['name' => 'Navaja Fina']);
        $this->get("/b/{$shop->slug}")->assertOk()->assertSee('Navaja Fina')->assertSee('Crear mi tarjeta');
    }

    public function test_customer_registers_gets_cookie_and_is_redirected_to_card(): void
    {
        $shop = $this->shop();

        $response = $this->post("/b/{$shop->slug}", ['name' => 'álex garcía', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1']);

        $pass = LoyaltyPass::firstOrFail();
        $response->assertRedirect(route('card.show', ['pass' => $pass, 'nuevo' => 1]));
        $response->assertCookie(CardCookie::name($shop->id), $pass->public_id);
        $this->assertDatabaseHas('customers', ['name' => 'Álex García', 'phone' => '600112233', 'barbershop_id' => $shop->id]);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $pass->public_id);
    }

    public function test_email_is_saved_lowercased(): void
    {
        $shop = $this->shop();
        $this->post("/b/{$shop->slug}", ['name' => 'Ana Ruiz', 'phone' => '611222333', 'email' => 'Ana@Example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertRedirect();
        $this->assertDatabaseHas('customers', ['email' => 'ana@example.com', 'phone' => '611222333']);
    }

    public function test_name_needs_first_and_last_name(): void
    {
        $shop = $this->shop();
        foreach (['Leo', 'Leo G', 'L García', 'Leo 3García'] as $i => $name) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.2.{$i}"])->post("/b/{$shop->slug}", ['name' => $name, 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertSessionHasErrors('name');
        }
        $this->assertSame(0, Customer::count());
    }

    public function test_phone_must_be_nine_digits_without_prefix(): void
    {
        $shop = $this->shop();
        foreach (['+34600112233', '0034600112233', '34600112233', '600 11 22 33', '600-112-233', '60011223', '6001122334', '6OO112233', '500112233', ''] as $i => $phone) {
            // IP distinta en cada intento para no chocar con el límite anti-abuso del formulario.
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => $phone, 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertSessionHasErrors('phone');
        }
        $this->assertSame(0, Customer::count());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '+34600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])
            ->assertSessionHasErrors(['phone' => 'Escribe solo los 9 números, sin +34.']);
    }

    public function test_landline_numbers_are_accepted(): void
    {
        $shop = $this->shop();
        $this->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '912345678', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, Customer::count());
    }

    public function test_duplicate_contact_does_not_reveal_existing_card(): void
    {
        $shop = $this->shop();
        $this->passFor($shop)->customer->update(['phone' => '600112233']);

        $response = $this->from("/b/{$shop->slug}")
            ->post("/b/{$shop->slug}", ['name' => 'Impostor Falso', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1']);

        $response->assertRedirect("/b/{$shop->slug}")->assertSessionHasErrors('phone');
        $response->assertCookieMissing(CardCookie::name($shop->id));
        $this->assertSame(1, Customer::count());
    }

    public function test_same_phone_can_register_in_another_barbershop(): void
    {
        $a = $this->shop();
        $b = $this->shop();
        $this->post("/b/{$a->slug}", ['name' => 'Leo García', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1']);
        $this->post("/b/{$b->slug}", ['name' => 'Leo García', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(2, Customer::count());
    }

    public function test_validation_consent_and_honeypot(): void
    {
        $shop = $this->shop();
        $this->post("/b/{$shop->slug}", ['name' => 'Leo García', 'phone' => '123'])->assertSessionHasErrors(['phone', 'consent']);
        $this->post("/b/{$shop->slug}", ['name' => 'Bot Malo', 'phone' => '600112233', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1', 'website' => 'spam'])->assertSessionHasErrors('website');
        $this->assertSame(0, Customer::count());
    }

    public function test_referral_gives_bonus_to_friend_now_and_to_referrer_on_first_visit(): void
    {
        $shop = $this->shop(['referral_bonus' => 1, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 2);

        $this->post("/b/{$shop->slug}", ['name' => 'Amigo Nuevo', 'phone' => '611222333', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1', 'ref' => strtolower($referrer->referral_code)]);

        $friend = LoyaltyPass::where('id', '!=', $referrer->id)->firstOrFail();
        $this->assertSame($referrer->id, $friend->referred_by);
        $this->assertSame(1, $friend->stamps);
        $this->assertSame(2, $referrer->fresh()->stamps, 'El que invita aún no recibe nada');

        // Primera visita real del amigo -> bonus para quien invitó (una sola vez).
        $friend->load('barbershop', 'customer');
        app(StampService::class)->stamp($friend, null, 'scanner', 'v1');
        app(StampService::class)->stamp($friend->fresh()->load('barbershop', 'customer'), null, 'scanner', 'v2');

        $this->assertSame(3, $referrer->fresh()->stamps);
        $this->assertDatabaseHas('transactions', ['pass_id' => $referrer->id, 'type' => 'referral_bonus', 'idempotency_key' => "ref:{$friend->id}:referrer"]);
    }

    public function test_referral_code_from_another_shop_is_ignored(): void
    {
        $other = $this->passFor($this->shop());
        $shop = $this->shop();

        $this->post("/b/{$shop->slug}", ['name' => 'Amigo Nuevo', 'phone' => '611222333', 'email' => 'cliente@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1', 'ref' => $other->referral_code]);

        $this->assertNull(LoyaltyPass::where('barbershop_id', $shop->id)->first()->referred_by);
    }

    public function test_card_page_and_dynamic_token_require_owner_cookie(): void
    {
        $pass = $this->passFor($this->shop());

        $this->get("/c/{$pass->public_id}")->assertOk()->assertSee($pass->customer->name)->assertSee('vinculada a otro móvil');
        $this->getJson("/c/{$pass->public_id}/token")->assertForbidden();

        $this->asCardOwner($pass)->getJson("/c/{$pass->public_id}/token")
            ->assertOk()
            ->assertJsonStructure(['token', 'refresh_in', 'version', 'stamps', 'required'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_signed_claim_link_links_card_to_new_device(): void
    {
        $pass = $this->passFor($this->shop());

        $this->get("/c/{$pass->public_id}/vincular")->assertForbidden();
        $url = CardController::claimUrl($pass);
        $this->get($url)->assertRedirect(route('card.show', ['pass' => $pass, 'clave' => 1]))->assertCookie(CardCookie::name($pass->barbershop_id), $pass->public_id);

        // Un solo uso: el mismo enlace ya no vale.
        $this->get($url)->assertStatus(410);
        // Firmado pero sin el código de un solo uso: tampoco.
        $this->get(\URL::temporarySignedRoute('card.claim', now()->addMinutes(15), ['pass' => $pass]))->assertStatus(410);
    }

    public function test_claim_link_expires(): void
    {
        $pass = $this->passFor($this->shop());
        $url = CardController::claimUrl($pass);
        $this->travel(16)->minutes();
        $this->get($url)->assertForbidden();
    }

    private function signupData(array $over = []): array
    {
        return $over + ['name' => 'Ana Ruiz', 'phone' => '611222333', 'email' => 'ana@example.com', 'password' => 'secreto123', 'password_confirmation' => 'secreto123', 'consent' => '1'];
    }

    public function test_email_is_required_and_must_be_valid(): void
    {
        $shop = $this->shop();
        foreach (['', 'no-es-un-email', 'a@@b.com', str_repeat('a', 120).'@example.com'] as $i => $email) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.3.{$i}"])
                ->post("/b/{$shop->slug}", $this->signupData(['email' => $email]))->assertSessionHasErrors('email');
        }
        $data = $this->signupData();
        unset($data['email']);
        $this->post("/b/{$shop->slug}", $data)->assertSessionHasErrors('email');
        $this->assertSame(0, Customer::count());
    }

    public function test_form_shows_required_email_field_in_order(): void
    {
        $shop = $this->shop();
        $html = $this->get("/b/{$shop->slug}")->assertOk()->assertSee('Correo electrónico')
            ->assertSee('Para enviarte tus citas y avisos. No lo compartimos.')->getContent();
        $this->assertMatchesRegularExpression('/id="email"[^>]*type="email"[^>]*required|type="email"[^>]*required[^>]*autocomplete="email"/', $html);
        $this->assertLessThan(strpos($html, 'id="email"'), strpos($html, 'id="phone"'));
        $this->assertLessThan(strpos($html, 'id="password"'), strpos($html, 'id="email"'));
    }

    public function test_duplicate_email_gives_generic_message_without_enumeration(): void
    {
        $shop = $this->shop();
        $this->passFor($shop)->customer->update(['phone' => '600112233', 'email' => 'dueno@example.com']);

        $byEmail = $this->from("/b/{$shop->slug}")->post("/b/{$shop->slug}", $this->signupData(['email' => 'Dueno@Example.com']));
        $byPhone = $this->from("/b/{$shop->slug}")->post("/b/{$shop->slug}", $this->signupData(['phone' => '600112233', 'email' => 'otro@example.com']));

        foreach ([$byEmail, $byPhone] as $r) {
            $r->assertRedirect("/b/{$shop->slug}")
                ->assertSessionHasErrors(['phone' => 'No hemos podido crear la tarjeta con estos datos. Si ya tienes tarjeta, inicia sesión con tu teléfono.'])
                ->assertSessionDoesntHaveErrors('email');
            $r->assertCookieMissing(CardCookie::name($shop->id));
        }
        $this->assertSame(1, Customer::count());
    }
}
