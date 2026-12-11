<?php

namespace Tests\Feature\BarberPass;

use App\Mail\SmtpTestMail;
use App\Models\User;
use App\Models\WalletSettings;
use App\Services\MailConfigurator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['is_platform_admin' => true]);
    }

    private function payload(array $over = []): array
    {
        return $over + [
            'mail_host' => 'smtp.ionos.es', 'mail_port' => 587, 'mail_username' => 'no-reply@tarjetas.example.com',
            'mail_password' => 'Secreto-SMTP-123', 'mail_encryption' => 'tls',
            'mail_from_address' => 'no-reply@tarjetas.example.com', 'mail_from_name' => 'BarberPass',
        ];
    }

    public function test_settings_are_saved_encrypted_and_password_never_echoed(): void
    {
        $this->actingAs($this->admin())->put('/empresa/correo', $this->payload())->assertSessionHasNoErrors();

        $raw = DB::table('wallet_settings')->first();
        $this->assertNotSame('Secreto-SMTP-123', $raw->mail_password);
        $this->assertSame('Secreto-SMTP-123', WalletSettings::current()->mail_password);

        $this->get('/empresa/correo')->assertOk()->assertDontSee('Secreto-SMTP-123')->assertSee('smtp.ionos.es');
    }

    public function test_blank_password_keeps_the_current_one(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put('/empresa/correo', $this->payload());
        $this->put('/empresa/correo', $this->payload(['mail_password' => '', 'mail_port' => 465, 'mail_encryption' => 'ssl']))->assertSessionHasNoErrors();

        $s = WalletSettings::current();
        $this->assertSame('Secreto-SMTP-123', $s->mail_password);
        $this->assertSame(465, $s->mail_port);
    }

    public function test_password_required_the_first_time_and_validation_rules(): void
    {
        $this->actingAs($this->admin());
        $this->put('/empresa/correo', $this->payload(['mail_password' => '']))->assertSessionHasErrors('mail_password');
        foreach ([
            ['mail_host' => 'no es host'], ['mail_host' => 'http://smtp.ionos.es'], ['mail_port' => 0], ['mail_port' => 70000],
            ['mail_port' => 'abc'], ['mail_encryption' => 'none'], ['mail_from_address' => 'sin arroba'], ['mail_host' => ['a.com']],
        ] as $bad) {
            $this->put('/empresa/correo', $this->payload($bad))->assertSessionHasErrors(array_key_first($bad));
        }
    }

    public function test_runtime_config_is_overridden_when_complete(): void
    {
        $this->actingAs($this->admin())->put('/empresa/correo', $this->payload());
        config(['mail.default' => 'log']);

        $this->assertTrue(app(MailConfigurator::class)->apply());

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.ionos.es', config('mail.mailers.smtp.host'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
        $this->assertSame('no-reply@tarjetas.example.com', config('mail.mailers.smtp.username'));
        $this->assertSame('Secreto-SMTP-123', config('mail.mailers.smtp.password'));
        $this->assertSame('no-reply@tarjetas.example.com', config('mail.from.address'));
    }

    public function test_configurator_never_breaks_when_not_configured_or_unreadable(): void
    {
        config(['mail.default' => 'log']);
        $this->assertFalse(app(MailConfigurator::class)->apply());
        $this->assertSame('log', config('mail.default'));

        DB::table('wallet_settings')->insert(['id' => 1, 'mail_host' => 'smtp.ionos.es', 'mail_port' => 587, 'mail_username' => 'a', 'mail_password' => 'basura-no-cifrada', 'mail_encryption' => 'tls', 'mail_from_address' => 'a@b.com']);
        $this->assertFalse(app(MailConfigurator::class)->apply());
        $this->assertSame('log', config('mail.default'));
    }

    public function test_warning_shown_until_configured(): void
    {
        $this->actingAs($this->admin());
        $this->get('/empresa/correo')->assertSee('no se envían hasta configurar el SMTP');
        $this->put('/empresa/correo', $this->payload());
        $this->get('/empresa/correo')->assertDontSee('no se envían hasta configurar el SMTP');
    }

    public function test_test_email_is_sent_to_the_admin(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->put('/empresa/correo', $this->payload());
        Mail::fake();

        $this->post('/empresa/correo/prueba')->assertSessionHas('status');

        Mail::assertSent(SmtpTestMail::class, fn ($m) => $m->hasTo($admin->email));
    }

    public function test_test_email_reports_sanitized_errors(): void
    {
        $this->actingAs($this->admin())->put('/empresa/correo', $this->payload(['mail_host' => 'localhost.invalid-host.test']));
        Mail::shouldReceive('purge')->andReturnNull();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException("fallo con Secreto-SMTP-123\nlinea 2"));

        $res = $this->post('/empresa/correo/prueba');

        $warning = session('warning');
        $this->assertStringContainsString('No se pudo enviar', $warning);
        $this->assertStringNotContainsString('Secreto-SMTP-123', $warning);
        $this->assertStringNotContainsString("\n", $warning);
    }

    public function test_only_platform_admins_can_access(): void
    {
        $shop = $this->shop();
        foreach ([$this->owner($shop), $this->barber($shop)] as $user) {
            $this->actingAs($user);
            $this->get('/empresa/correo')->assertForbidden();
            $this->put('/empresa/correo', $this->payload())->assertForbidden();
            $this->post('/empresa/correo/prueba')->assertForbidden();
        }
        auth()->logout();
        $this->get('/empresa/correo')->assertRedirect('/login');
    }
}
