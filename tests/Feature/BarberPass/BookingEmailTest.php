<?php

namespace Tests\Feature\BarberPass;

use App\Mail\BookingCancelledMail;
use App\Mail\BookingChangedMail;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReminderMail;
use App\Models\Booking;
use App\Models\User;
use App\Models\WalletSettings;
use App\Services\Booking\BookingService;
use App\Services\Calendar\Ics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Support\BarberPassHelpers;
use Tests\Support\BookingHelpers;
use Tests\TestCase;

class BookingEmailTest extends TestCase
{
    use BarberPassHelpers, BookingHelpers, RefreshDatabase;

    private function setup3(): array
    {
        $this->freezeNow(); // lunes 15-03-2027 08:00 Madrid
        $shop = $this->bookingShop(['name' => 'Barbería Norte', 'address' => 'Calle Mayor 1']);
        $service = $this->service($shop, 30);

        return [$shop, $service, $this->bookable($shop, [$service])];
    }

    private function confirmed(array $client = ['email' => 'ana@example.com'], string $when = '2027-03-16 10:00'): Booking
    {
        [$shop, $service, $barber] = $this->setup3();

        return $this->makeBooking($shop, $service, $barber, $when, $client);
    }

    public function test_confirmation_is_sent_with_ics_subject_and_links(): void
    {
        Mail::fake();
        [$shop, $service, $barber] = $this->setup3();

        $this->post("/b/{$shop->slug}/reservar", $this->bookingPayload($service, $barber, extra: ['email' => 'Ana@Example.com']))->assertRedirect();

        Mail::assertSent(BookingConfirmedMail::class, function (BookingConfirmedMail $m) {
            $html = $m->render();
            $this->assertTrue($m->hasTo('ana@example.com'));
            $this->assertSame('Cita confirmada en Barbería Norte', $m->envelope()->subject);
            $this->assertCount(1, $m->attachments());
            $this->assertSame('cita.ics', $m->attachments()[0]->as);
            $this->assertSame('text/calendar; method=PUBLISH; charset=UTF-8', $m->attachments()[0]->mime);
            $this->assertStringContainsString('BEGIN:VCALENDAR', Ics::forCustomer($m->booking, $m->shop));
            $this->assertStringContainsString('calendar.google.com/calendar/render', $html);
            $this->assertStringContainsString('/cita/'.$m->booking->manage_token, $html);
            $this->assertStringContainsString('Barbería Norte', $html);
            $this->assertStringContainsString('Calle Mayor 1', $html);
            $this->assertStringContainsString('martes, 16 de marzo · 10:00', mb_strtolower($html));

            return true;
        });
    }

    public function test_nothing_is_sent_without_email(): void
    {
        Mail::fake();
        $this->confirmed(['email' => null]);
        Mail::assertNothingSent();
    }

    public function test_invalid_email_is_rejected_and_hint_is_shown(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $this->post("/b/{$shop->slug}/reservar", $this->bookingPayload($service, $barber, extra: ['email' => 'no-es-email']))->assertSessionHasErrors('email');
        $this->get("/b/{$shop->slug}/reservar")->assertSee('Para enviarte la confirmación y un recordatorio el día antes');
    }

    public function test_mail_failure_does_not_break_the_booking(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp caído'));
        $booking = $this->confirmed();
        $this->assertNotNull($booking->id);
        $this->assertTrue($booking->fresh()->isConfirmed());
    }

    public function test_reschedule_and_cancel_send_mails(): void
    {
        Mail::fake();
        $booking = $this->confirmed();
        Mail::assertSent(BookingConfirmedMail::class, 1);

        $svc = app(BookingService::class);
        $svc->reschedule($booking, CarbonImmutable::parse('2027-03-17 11:00', 'Europe/Madrid')->utc());
        Mail::assertSent(BookingChangedMail::class, 1);

        $svc->cancel($booking);
        Mail::assertSent(BookingCancelledMail::class, fn ($m) => $m->hasTo('ana@example.com') && str_contains($m->envelope()->subject, 'Barbería Norte'));
    }

    public function test_shop_name_newlines_are_stripped_from_the_subject(): void
    {
        Mail::fake();
        [$shop, $service, $barber] = $this->setup3();
        $shop->forceFill(['name' => "Evil\r\nBcc: x@y.z"])->save();
        $this->makeBooking($shop->fresh(), $service, $barber, '2027-03-16 10:00', ['email' => 'ana@example.com']);
        Mail::assertSent(BookingConfirmedMail::class, fn ($m) => ! preg_match('/[\r\n]/', $m->envelope()->subject));
    }

    public function test_reminder_command_sends_once_in_window_only(): void
    {
        Mail::fake();
        [$shop, $service, $barber] = $this->setup3();
        // Ahora = lun 08:00 Madrid (07:00 UTC). Mañana 10:00 = +26 h -> dentro de la ventana.
        $in = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00', ['email' => 'in@example.com']);
        $tooEarly = $this->makeBooking($shop, $service, $barber, '2027-03-18 10:00', ['email' => 'early@example.com', 'phone' => '600000002']);
        $noEmail = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:30', ['email' => null, 'phone' => '600000005']);
        $optOut = $this->makeBooking($shop, $service, $barber, '2027-03-16 11:00', ['email' => 'out@example.com', 'phone' => '600000003']);
        Booking::whereKey($optOut->id)->update(['reminder_opt_out' => true]);
        $cancelled = $this->makeBooking($shop, $service, $barber, '2027-03-16 11:30', ['email' => 'c@example.com', 'phone' => '600000004']);
        app(BookingService::class)->cancel($cancelled);
        Mail::fake(); // ignora confirmaciones previas

        $this->artisan('barberpass:booking-reminders')->assertSuccessful();
        Mail::assertSent(BookingReminderMail::class, 1);
        Mail::assertSent(BookingReminderMail::class, function ($m) {
            return $m->hasTo('in@example.com')
                && $m->envelope()->subject === 'Recordatorio: mañana tienes cita en Barbería Norte'
                && str_contains($m->render(), 'cambia o cancela aquí');
        });
        $this->assertNotNull($in->fresh()->reminder_sent_at);
        $this->assertNull($tooEarly->fresh()->reminder_sent_at);

        $this->artisan('barberpass:booking-reminders')->assertSuccessful();
        Mail::assertSent(BookingReminderMail::class, 1); // idempotente
    }

    public function test_reminder_is_not_sent_for_past_bookings(): void
    {
        [$shop, $service, $barber] = $this->setup3();
        $b = $this->makeBooking($shop, $service, $barber, '2027-03-16 10:00', ['email' => 'in@example.com']);
        $this->travelTo(CarbonImmutable::parse('2027-03-16 12:00:00', 'UTC'));
        Mail::fake();
        $this->artisan('barberpass:booking-reminders')->assertSuccessful();
        Mail::assertNothingSent();
        $this->assertNull($b->fresh()->reminder_sent_at);
    }

    public function test_rescheduling_resets_the_reminder(): void
    {
        Mail::fake();
        $b = $this->confirmed();
        $this->artisan('barberpass:booking-reminders');
        $this->assertNotNull($b->fresh()->reminder_sent_at);
        app(BookingService::class)->reschedule($b, CarbonImmutable::parse('2027-03-16 12:00', 'Europe/Madrid')->utc());
        $this->assertNull($b->fresh()->reminder_sent_at);
    }

    public function test_cron_endpoint_requires_the_token(): void
    {
        $this->post('/cron/run')->assertUnauthorized();
        $this->post('/cron/run', [], ['X-Cron-Token' => 'mal'])->assertForbidden();

        WalletSettings::current()->forceFill(['cron_token' => 'secreto-de-prueba'])->save();
        $this->post('/cron/run', [], ['X-Cron-Token' => 'mal'])->assertForbidden();

        Mail::fake();
        $b = $this->confirmed();
        $this->post('/cron/run', [], ['X-Cron-Token' => 'secreto-de-prueba'])->assertNoContent();
        Mail::assertSent(BookingReminderMail::class, 1);
        $this->assertNotNull($b->fresh()->reminder_sent_at);
    }

    public function test_cron_token_is_generated_and_regenerated_in_the_platform_panel(): void
    {
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin)->get('/empresa/correo')->assertOk()->assertSee('Regenerar');
        $first = WalletSettings::current()->cron_token;
        $this->assertSame(40, strlen($first));
        $this->actingAs($admin)->post('/empresa/correo/cron-token')->assertRedirect();
        $this->assertNotSame($first, WalletSettings::current()->cron_token);
    }

    public function test_unsubscribe_link_is_signed_and_works(): void
    {
        $b = $this->confirmed();
        $url = URL::signedRoute('booking.unsubscribe', ['bookingToken' => $b->manage_token]);

        $this->get("/cita/{$b->manage_token}/recordatorios")->assertForbidden(); // sin firma
        $this->post("/cita/{$b->manage_token}/recordatorios")->assertForbidden();
        $this->get($url)->assertOk();
        $this->assertFalse($b->fresh()->reminder_opt_out);

        $this->post($url)->assertOk()->assertSee('No te enviaremos más recordatorios');
        $this->assertTrue($b->fresh()->reminder_opt_out);
    }

    public function test_lazy_trigger_runs_reminders_after_a_web_request_at_most_every_10_minutes(): void
    {
        config(['barberpass.lazy_scheduler' => true]);
        Mail::fake();
        $b = $this->confirmed();
        Mail::fake();

        $this->get('/');
        $this->assertNotNull($b->fresh()->reminder_sent_at);
        Mail::assertSent(BookingReminderMail::class, 1);

        $b2 = $this->makeBooking($b->barbershop, $b->service, $b->staff, '2027-03-16 12:00', ['email' => 'z@example.com']);
        $this->get('/'); // dentro de los 10 min: no vuelve a lanzar
        $this->assertNull($b2->fresh()->reminder_sent_at);
    }

    public function test_html_mail_renders_with_shop_and_calendar_link(): void
    {
        $b = $this->confirmed();
        $html = (new BookingConfirmedMail($b->load('barbershop')))->render();
        $this->assertStringContainsString('Barbería Norte', $html);
        $this->assertStringContainsString('Añadir a Google Calendar', $html);
        $this->assertStringContainsString('Gestionar mi cita', $html);
        $this->assertStringContainsString('archivo adjunto', $html);
    }
}
