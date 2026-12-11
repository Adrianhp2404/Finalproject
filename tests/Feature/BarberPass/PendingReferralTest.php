<?php

namespace Tests\Feature\BarberPass;

use App\Models\LoyaltyPass;
use App\Models\Transaction;
use App\Services\Stamps\StampService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

/** Si quien invita tiene la tarjeta llena, su sello queda pendiente y se suma al canjear. */
class PendingReferralTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private function service(): StampService
    {
        return app(StampService::class);
    }

    /** Crea un amigo invitado por $referrer y le pone su primer sello real. */
    private function friendVisits(LoyaltyPass $referrer, string $key): LoyaltyPass
    {
        $friend = $this->passFor($referrer->barbershop, 0, ['referred_by' => $referrer->id]);
        $this->service()->stamp($friend->load('barbershop', 'customer'), null, 'scanner', $key);

        return $friend;
    }

    public function test_full_card_keeps_bonus_pending_and_applies_it_on_redeem(): void
    {
        $shop = $this->shop(['stamps_required' => 5, 'referral_bonus' => 1, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 5);

        $friend = $this->friendVisits($referrer, 'v1');

        $referrer->refresh();
        $this->assertSame(5, $referrer->stamps);
        $this->assertSame(1, $referrer->pending_referral_stamps);
        $this->assertDatabaseHas('transactions', ['pass_id' => $referrer->id, 'idempotency_key' => "ref:{$friend->id}:referrer", 'delta' => 0]);

        $this->service()->redeem($referrer->load('barbershop'), $this->owner($shop), 'r1');

        $referrer->refresh();
        $this->assertSame(1, $referrer->stamps, 'El sello pendiente abre el nuevo ciclo');
        $this->assertSame(0, $referrer->pending_referral_stamps);
        $this->assertSame(1, $referrer->rewards_redeemed);
    }

    public function test_partial_room_adds_what_fits_and_keeps_the_rest(): void
    {
        $shop = $this->shop(['stamps_required' => 5, 'referral_bonus' => 3, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 4);

        $this->friendVisits($referrer, 'v1');

        $referrer->refresh();
        $this->assertSame(5, $referrer->stamps);
        $this->assertSame(2, $referrer->pending_referral_stamps);
    }

    public function test_many_friends_accumulate_up_to_the_cap_and_the_rest_stays_pending(): void
    {
        $shop = $this->shop(['stamps_required' => 4, 'referral_bonus' => 2, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 4);

        foreach (range(1, 3) as $i) {
            $this->friendVisits($referrer, "v{$i}");
        }
        $this->assertSame(6, $referrer->fresh()->pending_referral_stamps);

        $owner = $this->owner($shop);
        $this->service()->redeem($referrer->fresh()->load('barbershop'), $owner, 'r1');
        $referrer->refresh();
        $this->assertSame(4, $referrer->stamps, 'Hasta el tope');
        $this->assertSame(2, $referrer->pending_referral_stamps);

        $this->service()->redeem($referrer->load('barbershop'), $owner, 'r2');
        $referrer->refresh();
        $this->assertSame(2, $referrer->stamps);
        $this->assertSame(0, $referrer->pending_referral_stamps);
    }

    public function test_bonus_is_given_once_per_friend(): void
    {
        $shop = $this->shop(['stamps_required' => 5, 'referral_bonus' => 1, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 5);
        $friend = $this->friendVisits($referrer, 'v1');

        // Segunda visita del amigo, reintento del mismo sello y llamada directa repetida.
        $this->service()->stamp($friend->fresh()->load('barbershop', 'customer'), null, 'scanner', 'v2');
        $this->service()->stamp($friend->fresh()->load('barbershop', 'customer'), null, 'scanner', 'v1');
        $this->service()->referralBonus($referrer->fresh()->load('barbershop'), 1, "ref:{$friend->id}:referrer", 'x', keepOverflow: true);

        $this->assertSame(1, $referrer->fresh()->pending_referral_stamps);
        $this->assertSame(1, Transaction::where('pass_id', $referrer->id)->where('type', Transaction::TYPE_REFERRAL)->count());
    }

    public function test_redeem_is_idempotent_with_pending_stamps(): void
    {
        $shop = $this->shop(['stamps_required' => 3, 'referral_bonus' => 1, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 3);
        $this->friendVisits($referrer, 'v1');
        $owner = $this->owner($shop);

        $this->service()->redeem($referrer->fresh()->load('barbershop'), $owner, 'same');
        $this->service()->redeem($referrer->fresh()->load('barbershop'), $owner, 'same');

        $referrer->refresh();
        $this->assertSame(1, $referrer->stamps);
        $this->assertSame(1, $referrer->rewards_redeemed);
    }

    public function test_pending_stamps_are_shown_to_customer_and_owner(): void
    {
        $shop = $this->shop(['stamps_required' => 3, 'referral_bonus' => 2, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 3);
        $this->friendVisits($referrer, 'v1');

        $this->asCardOwner($referrer)->get(route('card.show', $referrer))->assertOk()->assertSee('Sellos de invitación pendientes');
        $this->actingAs($this->owner($shop))->get(route('admin.customers.show', $referrer->customer_id))->assertOk()->assertSee('Sellos de invitación pendientes');
    }

    public function test_deleting_customer_removes_pending_stamps(): void
    {
        $shop = $this->shop(['stamps_required' => 3, 'referral_bonus' => 1, 'cooldown_hours' => 0]);
        $referrer = $this->passFor($shop, 3);
        $this->friendVisits($referrer, 'v1');

        $this->actingAs($this->owner($shop))->delete(route('admin.customers.destroy', $referrer->customer_id))->assertRedirect();
        $this->assertNull(LoyaltyPass::find($referrer->id));
    }
}
