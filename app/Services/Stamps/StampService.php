<?php

namespace App\Services\Stamps;

use App\Exceptions\StampException;
use App\Models\LoyaltyPass;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Wallet\WalletNotifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de los sellos. Toda modificación de un pase pasa por aquí:
 *  - Se ejecuta en una transacción con bloqueo de fila sobre el pase.
 *  - Es idempotente por `idempotency_key` (reintentos/dobles lecturas no duplican).
 *  - Respeta el tope `stamps_required` y el cooldown entre sellos.
 *  - Sube `version` y programa la sincronización con Apple/Google Wallet.
 */
class StampService
{
    public function __construct(private readonly WalletNotifier $wallet) {}

    /**
     * Suma un sello por una visita.
     *
     * @throws StampException
     */
    public function stamp(LoyaltyPass $pass, ?User $staff, string $method, ?string $idempotencyKey = null, ?string $note = null): StampResult
    {
        $result = $this->apply($pass, $idempotencyKey, function (LoyaltyPass $locked) use ($staff, $method, $note, $idempotencyKey) {
            $shop = $locked->barbershop;

            if ($locked->stamps >= $shop->stamps_required) {
                throw StampException::cardFull();
            }

            if ($shop->cooldown_hours > 0 && $locked->last_stamp_at) {
                $retryAt = $locked->last_stamp_at->copy()->addHours($shop->cooldown_hours);
                if ($retryAt->isFuture()) {
                    throw StampException::cooldown($retryAt);
                }
            }

            $locked->stamps++;
            $locked->total_stamps++;
            $locked->last_stamp_at = now();

            return $this->record($locked, Transaction::TYPE_STAMP, $method, 1, $staff, $note, $idempotencyKey);
        });

        if (! $result->replayed) {
            $this->rewardReferrer($result->pass);
        }

        return $result;
    }

    /**
     * Antifraude de referidos: quien invita recibe su bonus cuando el invitado
     * hace su PRIMERA visita real (primer sello), no al registrarse.
     */
    private function rewardReferrer(LoyaltyPass $pass): void
    {
        if (! $pass->referred_by) {
            return;
        }
        $firstVisit = Transaction::where('pass_id', $pass->id)->where('type', Transaction::TYPE_STAMP)->count() === 1;
        $referrer = $firstVisit ? LoyaltyPass::with('barbershop')->find($pass->referred_by) : null;

        if ($referrer && $referrer->barbershop_id === $pass->barbershop_id) {
            $this->referralBonus(
                $referrer,
                $referrer->barbershop->referral_bonus,
                "ref:{$pass->id}:referrer",
                'Tu invitado '.$pass->customer->name.' hizo su primera visita',
                keepOverflow: true,
            );
        }
    }

    /**
     * Ajuste manual (+/-) del barbero. Ignora el cooldown pero respeta el tope.
     *
     * @throws StampException
     */
    public function adjust(LoyaltyPass $pass, User $staff, int $delta, ?string $note = null, ?string $idempotencyKey = null): StampResult
    {
        if ($delta === 0) {
            throw new \InvalidArgumentException('El ajuste no puede ser 0.');
        }

        return $this->apply($pass, $idempotencyKey, function (LoyaltyPass $locked) use ($staff, $delta, $note, $idempotencyKey) {
            $required = $locked->barbershop->stamps_required;

            if ($delta > 0 && $locked->stamps + $delta > $required) {
                throw StampException::cardFull();
            }
            if ($delta < 0 && $locked->stamps + $delta < 0) {
                throw StampException::empty();
            }

            $locked->stamps += $delta;
            $locked->total_stamps = max(0, $locked->total_stamps + $delta);

            return $this->record($locked, Transaction::TYPE_ADJUST, 'manual', $delta, $staff, $note, $idempotencyKey);
        });
    }

    /**
     * Bonus por referido: ignora cooldown y respeta el tope. Lo que no cabe se pierde,
     * salvo con $keepOverflow (quien invita): entonces queda pendiente y se suma al
     * canjear el premio. Idempotente por clave: una sola vez por amigo.
     */
    public function referralBonus(LoyaltyPass $pass, int $bonus, string $idempotencyKey, string $note, bool $keepOverflow = false): ?StampResult
    {
        if ($bonus <= 0) {
            return null;
        }

        try {
            return $this->apply($pass, $idempotencyKey, function (LoyaltyPass $locked) use ($bonus, $note, $idempotencyKey, $keepOverflow) {
                $delta = max(0, min($bonus, $locked->barbershop->stamps_required - $locked->stamps));
                $overflow = $keepOverflow ? $bonus - $delta : 0;
                if ($delta === 0 && $overflow === 0) {
                    throw StampException::cardFull();
                }
                $locked->stamps += $delta;
                $locked->total_stamps += $delta;
                $locked->pending_referral_stamps += $overflow;

                if ($overflow > 0) {
                    $note .= " ({$overflow} pendiente(s) para después de canjear)";
                }

                // La transacción se guarda aunque todo quede pendiente: así la clave garantiza una sola vez por amigo.
                return $this->record($locked, Transaction::TYPE_REFERRAL, 'referral', $delta, null, $note, $idempotencyKey);
            });
        } catch (StampException) {
            return null;
        }
    }

    /**
     * Canjea el premio: solo con la tarjeta completa. Reinicia el ciclo.
     *
     * @throws StampException
     */
    public function redeem(LoyaltyPass $pass, User $staff, ?string $idempotencyKey = null): StampResult
    {
        return $this->apply($pass, $idempotencyKey, function (LoyaltyPass $locked) use ($staff, $idempotencyKey) {
            $required = $locked->barbershop->stamps_required;
            if ($locked->stamps < $required) {
                throw StampException::notComplete();
            }

            $delta = -$locked->stamps;
            $locked->stamps = 0;
            $locked->rewards_redeemed++;
            $redeem = $this->record($locked, Transaction::TYPE_REDEEM, 'manual', $delta, $staff, $locked->barbershop->reward_text, $idempotencyKey);

            // Sellos de invitación que no cupieron: empiezan el nuevo ciclo (hasta el tope; el resto sigue pendiente).
            $pending = min($locked->pending_referral_stamps, $required);
            if ($pending > 0) {
                $locked->stamps = $pending;
                $locked->total_stamps += $pending;
                $locked->pending_referral_stamps -= $pending;
                $this->record($locked, Transaction::TYPE_REFERRAL, 'referral', $pending, null, 'Sellos de invitación pendientes', "redeem:{$redeem->id}:pending");
            }

            return $redeem;
        });
    }

    /**
     * @param  callable(LoyaltyPass): Transaction  $mutation
     */
    private function apply(LoyaltyPass $pass, ?string $idempotencyKey, callable $mutation): StampResult
    {
        try {
            return DB::transaction(function () use ($pass, $idempotencyKey, $mutation) {
                /** @var LoyaltyPass $locked */
                $locked = LoyaltyPass::query()->whereKey($pass->getKey())->lockForUpdate()->firstOrFail();
                $locked->setRelation('barbershop', $pass->barbershop);

                if ($idempotencyKey !== null && ($previous = $this->previous($idempotencyKey, $locked))) {
                    return $previous;
                }

                $wasComplete = $locked->isComplete();
                $transaction = $mutation($locked);
                $locked->bumpVersion();
                $locked->save();

                $this->wallet->passChanged($locked);

                $locked->load('customer');

                return new StampResult($locked, $transaction, false, ! $wasComplete && $locked->isComplete());
            });
        } catch (UniqueConstraintViolationException $e) {
            // Carrera entre dos peticiones con la misma clave: devolvemos la que ganó.
            if ($idempotencyKey !== null && ($previous = $this->previous($idempotencyKey, $pass->fresh()))) {
                return $previous;
            }
            throw $e;
        }
    }

    private function previous(string $key, LoyaltyPass $pass): ?StampResult
    {
        $transaction = Transaction::where('idempotency_key', $key)->first();
        if (! $transaction) {
            return null;
        }
        if ($transaction->pass_id !== $pass->id) {
            // Clave reutilizada para otro pase: no se acepta.
            throw new StampException('idempotency_conflict', 'Operación duplicada no válida.');
        }
        $pass->loadMissing('customer', 'barbershop');

        return new StampResult($pass, $transaction, true);
    }

    private function record(LoyaltyPass $pass, string $type, string $method, int $delta, ?User $staff, ?string $note, ?string $key): Transaction
    {
        return Transaction::create([
            'pass_id' => $pass->id,
            'barbershop_id' => $pass->barbershop_id,
            'type' => $type,
            'method' => $method,
            'delta' => $delta,
            'staff_id' => $staff?->id,
            'note' => $note !== null ? mb_substr($note, 0, 200) : null,
            'idempotency_key' => $key,
        ]);
    }
}
