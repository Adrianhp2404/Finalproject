<?php

namespace Tests\Feature\BarberPass;

use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

/** El NFC se retiró: solo QR. El historial antiguo debe seguir viéndose. */
class NfcRemovedTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_nfc_routes_no_longer_exist(): void
    {
        $shop = $this->shop();
        $this->get("/t/{$shop->slug}/abcdefabcdefabcdefabcdefabcdefab")->assertNotFound();
        $this->postJson('/nfc/claim', ['slug' => $shop->slug, 'secret' => 'abcdefabcdefabcdef'])->assertNotFound();
        $this->actingAs($this->owner($shop))->post('/admin/sesion-nfc')->assertNotFound();
        $this->assertFalse(Schema::hasTable('stamp_sessions'));
        $this->assertFalse(Schema::hasColumn('barbershops', 'nfc_tag_secret'));
    }

    public function test_old_nfc_transactions_still_render_in_history(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop, 2);
        foreach (['nfc_tag', 'web_nfc'] as $i => $method) {
            Transaction::create([
                'pass_id' => $pass->id, 'barbershop_id' => $shop->id, 'type' => 'stamp',
                'method' => $method, 'delta' => 1, 'idempotency_key' => "old-{$i}",
            ]);
        }

        $this->actingAs($this->owner($shop))->get(route('admin.customers.show', $pass->customer))
            ->assertOk()
            ->assertSee('NFC (antiguo)')
            ->assertDontSee('Grabar llavero');
    }

    public function test_panel_and_scanner_have_no_nfc(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        foreach (['/admin', '/admin/escaner'] as $url) {
            $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsStringIgnoringCase('nfc', strip_tags($html));
        }
    }
}
