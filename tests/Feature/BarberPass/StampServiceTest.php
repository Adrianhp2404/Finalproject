<?php

namespace Tests\Feature\BarberPass;

use App\Exceptions\StampException;
use App\Models\Transaction;
use App\Services\Stamps\StampService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class StampServiceTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private StampService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StampService::class);
    }

    public function test_stamp_adds_one_and_bumps_version(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);
        $staff = $this->barber($shop);

        $result = $this->service->stamp($pass, $staff, 'scanner', 'k1');

        $this->assertSame(1, $result->pass->stamps);
        $this->assertSame(2, $result->pass->fresh()->version);
        $this->assertNotNull($result->pass->fresh()->last_stamp_at);
        $this->assertDatabaseHas('transactions', ['pass_id' => $pass->id, 'type' => 'stamp', 'delta' => 1, 'staff_id' => $staff->id, 'method' => 'scanner']);
    }

    public function test_idempotency_key_prevents_duplicates(): void
    {
        $shop = $this->shop(['cooldown_hours' => 0]);
        $pass = $this->passFor($shop);

        $this->service->stamp($pass, null, 'scanner', 'same-key');
        $second = $this->service->stamp($pass, null, 'scanner', 'same-key');

        $this->assertTrue($second->replayed);
        $this->assertSame(1, $pass->fresh()->stamps);
        $this->assertSame(1, Transaction::count());
    }

    public function test_cooldown_blocks_second_stamp_and_reports_retry_time(): void
    {
        $shop = $this->shop(['cooldown_hours' => 12]);
        $pass = $this->passFor($shop);
        $this->service->stamp($pass, null, 'scanner', 'a');

        try {
            $this->service->stamp($pass, null, 'scanner', 'b');
            $this->fail('Debió aplicar el cooldown');
        } catch (StampException $e) {
            $this->assertSame('cooldown', $e->errorCode);
            $this->assertEqualsWithDelta(now()->addHours(12)->timestamp, $e->retryAt->timestamp, 5);
        }

        $this->travel(13)->hours();
        $this->assertSame(2, $this->service->stamp($pass, null, 'scanner', 'c')->pass->stamps);
    }

    public function test_full_card_rejects_stamps_and_flags_completion(): void
    {
        $shop = $this->shop(['stamps_required' => 4, 'cooldown_hours' => 0]);
        $pass = $this->passFor($shop, 3);

        $result = $this->service->stamp($pass, null, 'scanner', 'x');
        $this->assertTrue($result->completed);
        $this->assertTrue($result->pass->isComplete());

        $this->expectExceptionObject(StampException::cardFull());
        $this->service->stamp($pass, null, 'scanner', 'y');
    }

    public function test_redeem_requires_full_card_and_resets_cycle(): void
    {
        $shop = $this->shop(['stamps_required' => 4]);
        $staff = $this->owner($shop);
        $incomplete = $this->passFor($shop, 2);

        try {
            $this->service->redeem($incomplete, $staff, 'r0');
            $this->fail('No debe canjear una tarjeta incompleta');
        } catch (StampException $e) {
            $this->assertSame('not_complete', $e->errorCode);
        }

        $full = $this->passFor($shop, 4);
        $this->service->redeem($full, $staff, 'r1');
        $this->service->redeem($full, $staff, 'r1'); // doble clic: idempotente

        $full->refresh();
        $this->assertSame(0, $full->stamps);
        $this->assertSame(1, $full->rewards_redeemed);
        $this->assertDatabaseHas('transactions', ['pass_id' => $full->id, 'type' => 'redeem', 'delta' => -4]);
    }

    public function test_manual_adjust_respects_bounds_and_ignores_cooldown(): void
    {
        $shop = $this->shop(['stamps_required' => 4, 'cooldown_hours' => 24]);
        $staff = $this->barber($shop);
        $pass = $this->passFor($shop, 0, ['last_stamp_at' => now()]);

        $this->assertSame(1, $this->service->adjust($pass, $staff, 1, 'Olvidó el móvil', 'm1')->pass->stamps);

        try {
            $this->service->adjust($pass, $staff, -2, null, 'm2');
            $this->fail('No puede quedar en negativo');
        } catch (StampException $e) {
            $this->assertSame('empty', $e->errorCode);
        }
        $this->assertDatabaseHas('transactions', ['note' => 'Olvidó el móvil', 'type' => 'adjust']);
    }

    public function test_idempotency_key_cannot_be_reused_for_another_pass(): void
    {
        $shop = $this->shop();
        $this->service->stamp($this->passFor($shop), null, 'scanner', 'shared');

        $this->expectException(StampException::class);
        $this->service->stamp($this->passFor($shop), null, 'scanner', 'shared');
    }
}
