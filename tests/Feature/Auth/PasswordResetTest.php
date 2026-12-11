<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const STRONG = 'ClaveNueva2026';

    public function test_forgot_password_screen_renders(): void
    {
        $this->get('/forgot-password')->assertOk();
    }

    public function test_response_is_identical_for_existing_and_unknown_emails(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $a = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);
        $b = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nadie@ejemplo.com']);

        $a->assertRedirect('/forgot-password')->assertSessionHas('status', PasswordResetLinkController::GENERIC_STATUS)->assertSessionHasNoErrors();
        $b->assertRedirect('/forgot-password')->assertSessionHas('status', PasswordResetLinkController::GENERIC_STATUS)->assertSessionHasNoErrors();
        $this->assertSame($a->getStatusCode(), $b->getStatusCode());

        Notification::assertSentTo($user, ResetPasswordNotification::class);
        Notification::assertSentTimes(ResetPasswordNotification::class, 1);
    }

    public function test_broker_throttle_does_not_change_the_response(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);
        $second = $this->post('/forgot-password', ['email' => $user->email]);

        $second->assertSessionHas('status', PasswordResetLinkController::GENERIC_STATUS)->assertSessionHasNoErrors();
    }

    public function test_per_email_limit_silently_skips_sending(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $key = 'pw-email:'.hash('sha256', $user->email);
        for ($i = 0; $i < 3; $i++) {
            RateLimiter::hit($key, 3600);
        }

        $this->post('/forgot-password', ['email' => strtoupper($user->email)])
            ->assertSessionHas('status', PasswordResetLinkController::GENERIC_STATUS)
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_per_ip_limit_applies(): void
    {
        Notification::fake();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "x{$i}@ejemplo.com"])->assertSessionHasNoErrors();
        }
        $this->post('/forgot-password', ['email' => 'x9@ejemplo.com'])->assertStatus(429);
    }

    public function test_response_time_is_padded(): void
    {
        config(['auth.forgot_min_ms' => 300]);
        $start = hrtime(true);
        $this->post('/forgot-password', ['email' => 'nadie@ejemplo.com']);
        $this->assertGreaterThanOrEqual(230, (hrtime(true) - $start) / 1e6);
    }

    public function test_invalid_email_formats_are_rejected(): void
    {
        foreach (['con espacios@ejemplo.com', 'sin-arroba', 'a@b', ['a@b.com'], str_repeat('a', 250).'@ejemplo.com'] as $bad) {
            $this->post('/forgot-password', ['email' => $bad])->assertSessionHasErrors('email');
        }
    }

    public function test_reset_link_is_absolute_and_token_lives_30_minutes(): void
    {
        $this->assertSame(30, config('auth.passwords.users.expire'));
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use ($user) {
            $mail = $n->toMail($user);
            $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/reset-password/'.$n->token, $mail->actionUrl);
            $this->assertSame('Restablece tu contraseña de BarberPass', $mail->subject);

            return true;
        });
    }

    public function test_reset_page_has_no_referrer_and_no_store(): void
    {
        $res = $this->get('/reset-password/abc123');

        $res->assertOk();
        $res->assertSee('<meta name="referrer" content="no-referrer">', false);
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $res->headers->get('Referrer-Policy'));
    }

    public function test_password_can_be_reset_once_and_notifies_the_user(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        $oldRemember = $user->remember_token;

        $payload = ['token' => $token, 'email' => $user->email, 'password' => self::STRONG, 'password_confirmation' => self::STRONG];
        $this->post('/reset-password', $payload)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Contraseña cambiada. Ya puedes entrar.');

        $this->assertGuest();
        $this->assertTrue(Hash::check(self::STRONG, $user->refresh()->password));
        $this->assertNotSame($oldRemember, $user->remember_token);
        Notification::assertSentTo($user, PasswordChangedNotification::class);

        // Segundo uso: el token ya no vale y el mensaje es genérico.
        $this->post('/reset-password', $payload)
            ->assertSessionHasErrors(['email' => NewPasswordController::INVALID_LINK]);
    }

    public function test_reset_deletes_the_users_database_sessions(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });
        DB::table('sessions')->insert([
            ['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
            ['id' => 's2', 'user_id' => $other->id, 'payload' => '', 'last_activity' => time()],
        ]);
        config(['session.driver' => 'database']);

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => self::STRONG, 'password_confirmation' => self::STRONG]);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count());
    }

    public function test_token_expires_after_30_minutes(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);
        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->travel(31)->minutes();

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => self::STRONG, 'password_confirmation' => self::STRONG])
            ->assertSessionHasErrors(['email' => NewPasswordController::INVALID_LINK]);
        $this->assertFalse(Hash::check(self::STRONG, $user->refresh()->password));
    }

    public function test_unknown_email_and_bad_token_give_the_same_error(): void
    {
        $user = User::factory()->create();
        $base = ['token' => 'tokenfalso', 'password' => self::STRONG, 'password_confirmation' => self::STRONG];

        $this->post('/reset-password', $base + ['email' => $user->email])->assertSessionHasErrors(['email' => NewPasswordController::INVALID_LINK]);
        $this->post('/reset-password', $base + ['email' => 'nadie@ejemplo.com'])->assertSessionHasErrors(['email' => NewPasswordController::INVALID_LINK]);
    }

    public function test_weak_passwords_are_rejected(): void
    {
        foreach (['corta1A', 'todominusculas123', 'TODOMAYUSCULAS123', 'SinNumerosAqui', str_repeat('Aa1', 30)] as $weak) {
            $this->post('/reset-password', ['token' => 'x', 'email' => 'a@ejemplo.com', 'password' => $weak, 'password_confirmation' => $weak])
                ->assertSessionHasErrors('password');
        }
    }

    public function test_reset_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post('/reset-password', ['token' => 'x', 'email' => 'a@ejemplo.com', 'password' => self::STRONG, 'password_confirmation' => self::STRONG]);
        }
        $this->post('/reset-password', ['token' => 'x', 'email' => 'a@ejemplo.com', 'password' => self::STRONG, 'password_confirmation' => self::STRONG])->assertStatus(429);
    }
}
