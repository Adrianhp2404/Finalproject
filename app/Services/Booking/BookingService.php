<?php

namespace App\Services\Booking;

use App\Exceptions\BookingException;
use App\Models\Barbershop;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Services\Wallet\WalletNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Altas, cambios y cancelaciones de citas. Lo usan la web pública y el panel.
 *
 * Concurrencia: la exclusión de solapes NO la garantiza un índice único (no hay índices parciales
 * portables entre MariaDB y SQLite). En su lugar, cada alta/cambio ocurre en una transacción que
 * bloquea la fila del barbero (SELECT … FOR UPDATE) y vuelve a comprobar disponibilidad y solapes
 * con datos frescos: dos reservas simultáneas del mismo barbero se serializan y la segunda falla.
 */
class BookingService
{
    public function __construct(private readonly Availability $availability) {}

    /** Tras confirmar un cambio: refresco del pase de Wallet del cliente. */
    private function afterChange(Booking $booking): void
    {
        $this->syncWallet($booking);
    }

    /** Refresca el pase del cliente (próxima cita). Se ejecuta tras responder (en consola/tests, al momento); nunca lanza. */
    private function syncWallet(Booking $booking): void
    {
        if (! $booking->customer_id) {
            return;
        }
        $run = function () use ($booking): void {
            try {
                app(WalletNotifier::class)->bookingChanged($booking);
            } catch (Throwable) {
                // Un fallo de Wallet nunca rompe una reserva.
            }
        };
        app()->runningInConsole() ? $run() : app()->terminating($run);
    }

    /**
     * @param  array{name: string, phone: ?string, email: ?string, customer_id: ?int}  $client
     * @param  int|null  $staffId  null = «cualquiera» (se asigna el barbero libre con menos citas ese día)
     * @param  bool  $force  solo panel: ignora horario/ausencias/cierres, pero nunca permite solapes
     *
     * @throws BookingException
     */
    public function book(
        Barbershop $shop,
        Service $service,
        ?int $staffId,
        CarbonImmutable $startsAtUtc,
        array $client,
        string $source = Booking::SOURCE_ONLINE,
        ?string $idempotencyKey = null,
        bool $force = false,
        ?string $notes = null,
    ): Booking {
        $panel = $source === Booking::SOURCE_PANEL;
        $force = $force && $panel;

        if ($service->barbershop_id !== $shop->id || ! $service->active) {
            throw BookingException::invalid('Ese servicio no está disponible.');
        }
        if ($idempotencyKey && ($existing = $this->existing($shop, $idempotencyKey))) {
            return $existing;
        }

        try {
            $booking = DB::transaction(function () use ($shop, $service, $staffId, $startsAtUtc, $client, $source, $idempotencyKey, $force, $notes, $panel) {
                $endsAt = $startsAtUtc->addMinutes($service->duration_minutes);
                $buffer = (int) $shop->booking_buffer;

                if (! $panel) {
                    $max = (int) $shop->booking_max_active_per_phone;
                    if ($max > 0 && ! empty($client['phone'])) {
                        $active = Booking::where('barbershop_id', $shop->id)
                            ->where('customer_phone', $client['phone'])
                            ->where('status', Booking::STATUS_CONFIRMED)
                            ->where('starts_at', '>', CarbonImmutable::now('UTC'))
                            ->count();
                        if ($active >= $max) {
                            throw BookingException::tooMany($max);
                        }
                    }
                }

                $candidates = $staffId
                    ? [$staffId]
                    : $this->availability->staffAt($shop, $service, $startsAtUtc, $panel);

                foreach ($candidates as $candidate) {
                    // Bloqueo de la fila del barbero: serializa las reservas concurrentes.
                    $member = User::whereKey($candidate)
                        ->where('barbershop_id', $shop->id)
                        ->whereIn('role', Availability::staffRoles())
                        ->lockForUpdate()->first();
                    if (! $member) {
                        continue;
                    }
                    $ok = $force
                        ? ! $this->availability->overlaps($member->id, $startsAtUtc, $endsAt, $buffer)
                        : $this->availability->isAvailable($shop, $service, $member, $startsAtUtc, $panel)
                            && ! $this->availability->overlaps($member->id, $startsAtUtc, $endsAt, $buffer);
                    if (! $ok) {
                        continue;
                    }

                    $booking = new Booking;
                    $booking->forceFill([
                        'barbershop_id' => $shop->id,
                        'service_id' => $service->id,
                        'staff_id' => $member->id,
                        'customer_id' => $client['customer_id'] ?? null,
                        'customer_name' => $client['name'],
                        'customer_phone' => $client['phone'] ?? null,
                        'customer_email' => $client['email'] ?? null,
                        'starts_at' => $startsAtUtc,
                        'ends_at' => $endsAt,
                        'duration_minutes' => $service->duration_minutes,
                        'service_name' => $service->name,
                        'price_cents' => $service->price_cents,
                        'status' => Booking::STATUS_CONFIRMED,
                        'source' => $source,
                        'manage_token' => Str::random(40),
                        'idempotency_key' => $idempotencyKey,
                        'notes' => $notes,
                        'sequence' => 0,
                    ])->save();

                    return $booking;
                }

                throw BookingException::taken();
            });
            $this->afterChange($booking);
            app(BookingMailer::class)->send(BookingMailer::CONFIRMED, $booking);

            return $booking;
        } catch (UniqueConstraintViolationException $e) {
            // Doble envío simultáneo con el mismo token: devolvemos la cita ya creada.
            if ($idempotencyKey && ($existing = $this->existing($shop, $idempotencyKey))) {
                return $existing;
            }
            throw $e;
        }
    }

    /**
     * Cambia la hora (y opcionalmente el barbero, solo panel). Mantiene el id y sube `sequence`.
     *
     * @throws BookingException
     */
    public function reschedule(Booking $booking, CarbonImmutable $newStartUtc, bool $panel = false, bool $force = false, ?int $newStaffId = null): Booking
    {
        $force = $force && $panel;

        $updated = DB::transaction(function () use ($booking, $newStartUtc, $panel, $force, $newStaffId) {
            $fresh = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->isConfirmed()) {
                throw BookingException::invalid('Esta cita ya no se puede cambiar.');
            }
            $shop = Barbershop::findOrFail($fresh->barbershop_id);
            $service = $fresh->service_id ? Service::find($fresh->service_id) : null;
            $staffId = $panel && $newStaffId ? $newStaffId : $fresh->staff_id;
            $member = $staffId ? User::whereKey($staffId)->where('barbershop_id', $shop->id)
                ->whereIn('role', Availability::staffRoles())->lockForUpdate()->first() : null;
            if (! $member || (! $service && ! $force)) {
                throw BookingException::invalid('No se puede cambiar esta cita: el servicio o el barbero ya no existen.');
            }

            $duration = $fresh->duration_minutes;
            $endsAt = $newStartUtc->addMinutes($duration);
            $buffer = (int) $shop->booking_buffer;
            $ok = $force
                ? ! $this->availability->overlaps($member->id, $newStartUtc, $endsAt, $buffer, $fresh->id)
                : $this->availability->isAvailable($shop, $service, $member, $newStartUtc, $panel, $fresh->id, $duration)
                    && ! $this->availability->overlaps($member->id, $newStartUtc, $endsAt, $buffer, $fresh->id);
            if (! $ok) {
                throw BookingException::taken();
            }

            $fresh->forceFill([
                'staff_id' => $member->id,
                'starts_at' => $newStartUtc,
                'ends_at' => $endsAt,
                'sequence' => $fresh->sequence + 1,
                'reminder_sent_at' => null, // nueva hora = nuevo recordatorio
            ])->save();

            return $fresh;
        });
        $this->afterChange($updated);
        app(BookingMailer::class)->send(BookingMailer::CHANGED, $updated);

        return $updated;
    }

    public function cancel(Booking $booking): Booking
    {
        $cancelledNow = false;
        $result = DB::transaction(function () use ($booking, &$cancelledNow) {
            $fresh = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === Booking::STATUS_CANCELLED) {
                return $fresh;
            }
            if (! $fresh->isConfirmed()) {
                throw BookingException::invalid('Esta cita ya no se puede cancelar.');
            }
            $fresh->forceFill([
                'status' => Booking::STATUS_CANCELLED,
                'cancelled_at' => CarbonImmutable::now('UTC'),
                'sequence' => $fresh->sequence + 1,
            ])->save();
            $cancelledNow = true;

            return $fresh;
        });
        if ($cancelledNow) {
            $this->afterChange($result);
            app(BookingMailer::class)->send(BookingMailer::CANCELLED, $result);
        }

        return $result;
    }

    /** Marca la cita como realizada o como «no vino». */
    public function finish(Booking $booking, string $status): Booking
    {
        if (! in_array($status, [Booking::STATUS_COMPLETED, Booking::STATUS_NO_SHOW], true)) {
            throw new \InvalidArgumentException('Estado no válido.');
        }
        if ($booking->status === Booking::STATUS_CANCELLED) {
            throw BookingException::invalid('Una cita cancelada no se puede marcar.');
        }
        $booking->forceFill(['status' => $status])->save();
        $this->afterChange($booking);

        return $booking;
    }

    private function existing(Barbershop $shop, string $key): ?Booking
    {
        return Booking::where('barbershop_id', $shop->id)->where('idempotency_key', $key)->first();
    }
}
