<?php

namespace Tests\Feature\BarberPass;

use App\Models\AccessRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_renders_and_request_reaches_company_panel(): void
    {
        $this->get('/')->assertOk()->assertSee('La tarjeta de sellos');

        $this->post('/solicitar', [
            'name' => 'Lucía', 'shop_name' => 'Barbería Norte', 'contact' => 'lucia@example.com', 'consent' => '1',
        ])->assertRedirect(route('home').'#solicitud')->assertSessionHas('requested');

        $req = AccessRequest::firstOrFail();
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $this->actingAs($admin)->get('/empresa')->assertSee('Barbería Norte');
        $this->get('/empresa/barberias/nueva?solicitud='.$req->id)->assertSee('lucia@example.com', false);

        $this->post('/empresa/barberias', [
            'name' => 'Barbería Norte', 'owner_name' => 'Lucía', 'owner_email' => 'lucia@example.com', 'solicitud' => $req->id,
        ])->assertRedirect();
        $this->assertNotNull($req->fresh()->handled_at);
    }

    public function test_request_validation_and_honeypot(): void
    {
        $this->post('/solicitar', ['name' => 'X', 'shop_name' => 'Y', 'contact' => 'nada'])
            ->assertSessionHasErrors(['contact', 'consent']);

        $this->post('/solicitar', ['website' => 'spam', 'name' => 'B', 'shop_name' => 'B', 'contact' => 'b@b.es', 'consent' => '1']);
        $this->assertSame(0, AccessRequest::count());
    }
}
