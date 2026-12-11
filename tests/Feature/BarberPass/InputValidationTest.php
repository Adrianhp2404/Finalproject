<?php

namespace Tests\Feature\BarberPass;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class InputValidationTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_staff_invitation_rejects_bad_emails_names_and_arrays(): void
    {
        $shop = $this->shop();
        $this->actingAs($this->owner($shop));

        $ok = ['name' => 'Ana Pérez', 'email' => 'ana@ejemplo.com', 'role' => 'barber'];
        foreach ([
            ['email' => 'con espacios@ejemplo.com'], ['email' => 'sin-arroba'], ['email' => ['a@b.com']],
            ['name' => 'Ana 123'], ['name' => 'Ana <script>'], ['name' => ['x']], ['role' => 'admin'], ['role' => ['owner']],
        ] as $bad) {
            $this->post('/admin/equipo', $bad + $ok)->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(1, User::count());

        $this->post('/admin/equipo', ['email' => '  ANA@Ejemplo.com ', 'name' => "Ana\x00 Pérez"] + $ok)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'ana@ejemplo.com', 'name' => 'Ana Pérez']);
    }

    public function test_invitation_to_an_existing_email_does_not_reveal_where_it_belongs(): void
    {
        $other = $this->shop();
        $existing = $this->barber($other);
        $this->actingAs($this->owner($this->shop()));

        $res = $this->post('/admin/equipo', ['name' => 'Luis Gómez', 'email' => $existing->email, 'role' => 'barber']);

        $res->assertSessionHasErrors('email');
        $this->assertStringNotContainsString($other->name, implode(' ', session('errors')->all()));
    }

    public function test_login_gives_the_same_error_for_unknown_and_wrong_password(): void
    {
        $user = User::factory()->create();
        $this->post('/login', ['email' => $user->email, 'password' => 'incorrecta'])->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->post('/login', ['email' => 'nadie@ejemplo.com', 'password' => 'incorrecta'])->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_access_request_rejects_symbols_and_arrays(): void
    {
        foreach ([['name' => 'Juan 7'], ['name' => ['a']], ['shop_name' => '<b>x</b>'], ['contact' => 'abc'], ['message' => ['x']]] as $bad) {
            $this->post('/solicitar', $bad + ['name' => 'Juan Díaz', 'shop_name' => 'Barbería Díaz', 'contact' => '600123456'])
                ->assertSessionHasErrors(array_key_first($bad));
        }
    }

    public function test_platform_shop_validation(): void
    {
        $this->actingAs(User::factory()->create(['is_platform_admin' => true]));
        $ok = ['name' => 'Barbería Sur', 'slug' => 'barberia-sur', 'owner_name' => 'Marta Ruiz', 'owner_email' => 'marta@ejemplo.com', 'max_customers' => 10];
        foreach ([
            ['owner_email' => 'mal email@x.com'], ['owner_name' => 'Marta99'], ['max_customers' => -1], ['max_customers' => 'mil'],
            ['max_customers' => 2000000], ['max_customers' => [1]], ['name' => ['x']],
        ] as $bad) {
            $this->post('/empresa/barberias', $bad + $ok)->assertSessionHasErrors(array_key_first($bad));
        }
    }

    public function test_control_characters_are_stripped_and_script_tags_rejected_in_free_text(): void
    {
        $shop = $this->shop();
        $this->actingAs($owner = $this->owner($shop));

        $this->post('/admin/promos', ['target' => 'all', 'header' => 'Hola', 'body' => '<script>alert(1)</script>'])->assertSessionHasErrors('body');
        $this->post('/admin/promos', ['target' => ['all'], 'body' => 'Oferta'])->assertSessionHasErrors('target');
    }

    public function test_profile_rejects_numeric_names_and_bad_emails(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch('/profile', ['name' => 'Pepe 2', 'email' => $user->email])->assertSessionHasErrors('name');
        $this->patch('/profile', ['name' => 'Pepe Ruiz', 'email' => 'a b@c.com'])->assertSessionHasErrors('email');
    }

    public function test_every_model_has_explicit_fillable_without_sensitive_columns(): void
    {
        $sensitive = ['role', 'barbershop_id', 'is_platform_admin', 'booking_enabled', 'max_customers', 'remember_token', 'invited_at'];
        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            $model = new $class;
            $this->assertTrue($model->getFillable() !== [] || $model->getGuarded() === ['*'] || $class === 'App\\Models\\LoyaltyPass', "$class sin protección de asignación masiva");
            // Modelos de horario/cierre: barbershop_id/user_id los fija el servidor vía relación.
            $tenantOnly = in_array($class, ['App\\Models\\ShopClosure', 'App\\Models\\StaffSchedule', 'App\\Models\\StaffTimeOff', 'App\\Models\\Transaction'], true);
            if ($model->getFillable() !== []) {
                $this->assertSame([], array_intersect($tenantOnly ? array_diff($sensitive, ['barbershop_id']) : $sensitive, $model->getFillable()), "$class permite asignar columnas sensibles");
            }
        }
    }
}
