<?php

namespace Tests\Feature\BarberPass;

use App\Models\User;
use App\Models\WalletSettings;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SafeEncryptedTest extends TestCase
{
    use RefreshDatabase;

    public function test_credentials_encrypted_with_another_key_count_as_missing(): void
    {
        $s = WalletSettings::current();
        $s->fill(['google_issuer_id' => '123', 'google_service_account' => '{"a":1}'])->save();
        $this->assertTrue(WalletSettings::current()->hasGoogle());

        // Simula una reinstalación con otra APP_KEY: el valor guardado ya no se puede descifrar.
        DB::table('wallet_settings')->update(['google_service_account' => 'eyJpdiI6ImJhc3VyYSJ9']);

        $this->assertNull(WalletSettings::current()->google_service_account);
        $this->assertFalse(WalletSettings::current()->hasGoogle());
    }

    public function test_panel_does_not_break_with_credentials_from_another_app_key(): void
    {
        // Cifrado con OTRA clave real (MAC válido para esa clave, inválido para la actual).
        $other = new Encrypter(random_bytes(32), 'aes-256-cbc');
        DB::table('wallet_settings')->insert([
            'id' => 1,
            'google_issuer_id' => '3388000000000000000',
            'google_service_account' => $other->encryptString('{"client_email":"x@y.z"}'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $this->actingAs($admin)->get('/empresa')->assertOk();
        $this->actingAs($admin)->get('/empresa/wallet')->assertOk()
            ->assertSee('Las credenciales guardadas no se pueden leer')
            ->assertSee('Google: clave JSON');
    }
}
