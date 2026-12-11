<?php

namespace Tests\Feature\BarberPass;

use App\Models\User;
use App\Support\Invitations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    public function test_owner_invites_owners_and_barbers(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->post('/admin/equipo', ['name' => 'Ana', 'email' => 'ana@example.com', 'role' => 'owner'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post('/admin/equipo', ['name' => 'Luis', 'email' => 'luis@example.com', 'role' => 'barber'])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'ana@example.com')->first()->isOwner());
        $this->assertFalse(User::where('email', 'luis@example.com')->first()->isOwner());
        $this->assertSame($shop->id, User::where('email', 'ana@example.com')->first()->barbershop_id);

        $this->actingAs($owner)->get('/admin/equipo')->assertOk()->assertSee('Hacer dueño')->assertSee('Pasar a barbero');
    }

    public function test_invalid_role_is_rejected(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);

        foreach (['admin', 'platform', '', 'OWNER'] as $role) {
            $this->actingAs($owner)->post('/admin/equipo', ['name' => 'X', 'email' => "x{$role}@example.com", 'role' => $role])->assertSessionHasErrors('role');
        }
        $this->assertSame(1, User::count());

        $barber = $this->barber($shop);
        $this->actingAs($owner)->patch("/admin/equipo/{$barber->id}/rol", ['role' => 'superadmin'])->assertSessionHasErrors('role');
        $this->assertFalse($barber->fresh()->isOwner());
    }

    public function test_owner_changes_roles_both_ways(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $barber = $this->barber($shop);

        $this->actingAs($owner)->patch("/admin/equipo/{$barber->id}/rol", ['role' => 'owner'])->assertRedirect();
        $this->assertTrue($barber->fresh()->isOwner());

        $this->actingAs($owner)->patch("/admin/equipo/{$barber->id}/rol", ['role' => 'barber'])->assertRedirect();
        $this->assertFalse($barber->fresh()->isOwner());
    }

    public function test_last_owner_cannot_be_demoted_or_deleted(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);

        $this->actingAs($owner)->patch("/admin/equipo/{$owner->id}/rol", ['role' => 'barber'])->assertSessionHasErrors('team');
        $this->assertTrue($owner->fresh()->isOwner());

        // Con otro dueño sí puede pasar a barbero.
        $second = $this->owner($shop);
        $this->actingAs($owner)->patch("/admin/equipo/{$owner->id}/rol", ['role' => 'barber'])->assertRedirect(route('admin.dashboard'));
        $this->assertFalse($owner->fresh()->isOwner());

        // Ahora $second es el único dueño: nadie puede quitarlo.
        $this->actingAs($second)->patch("/admin/equipo/{$second->id}/rol", ['role' => 'barber'])->assertSessionHasErrors('team');
        $this->actingAs($second)->delete("/admin/equipo/{$second->id}")->assertForbidden();
        $this->assertTrue($second->fresh()->isOwner());
    }

    public function test_owner_can_delete_another_owner_but_not_self(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $other = $this->owner($shop);

        $this->actingAs($owner)->delete("/admin/equipo/{$owner->id}")->assertForbidden();
        $this->actingAs($owner)->delete("/admin/equipo/{$other->id}")->assertRedirect();
        $this->assertNull($other->fresh());
    }

    public function test_barber_cannot_manage_team(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $barber = $this->barber($shop);

        $this->actingAs($barber)->get('/admin/equipo')->assertForbidden();
        $this->actingAs($barber)->post('/admin/equipo', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'owner'])->assertForbidden();
        $this->actingAs($barber)->patch("/admin/equipo/{$barber->id}/rol", ['role' => 'owner'])->assertForbidden();
        $this->actingAs($barber)->delete("/admin/equipo/{$owner->id}")->assertForbidden();

        $this->assertFalse($barber->fresh()->isOwner());
        $this->assertSame(2, User::count());
    }

    public function test_owner_of_another_shop_cannot_touch_members(): void
    {
        $shop = $this->shop();
        $barber = $this->barber($shop);
        $owner = $this->owner($shop);
        $intruder = $this->owner($this->shop());

        $this->actingAs($intruder)->patch("/admin/equipo/{$barber->id}/rol", ['role' => 'owner'])->assertNotFound();
        $this->actingAs($intruder)->delete("/admin/equipo/{$owner->id}")->assertNotFound();
        $this->actingAs($intruder)->post("/admin/equipo/{$barber->id}/enlace")->assertNotFound();

        $this->assertFalse($barber->fresh()->isOwner());
        $this->assertNotNull($owner->fresh());
    }

    public function test_invitation_link_is_single_use(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);
        $this->actingAs($owner)->post('/admin/equipo', ['name' => 'Ana', 'email' => 'ana@example.com', 'role' => 'owner']);
        auth()->logout();

        $ana = User::where('email', 'ana@example.com')->firstOrFail();
        $url = Invitations::url($ana);
        $this->get($url)->assertOk();
        $this->post($url, ['password' => 'Clave12345x', 'password_confirmation' => 'Clave12345x'])->assertRedirect(route('dashboard'));
        auth()->logout();

        $this->get($url)->assertRedirect(route('login'));
        $this->post($url, ['password' => 'Otra12345xx', 'password_confirmation' => 'Otra12345xx'])->assertRedirect(route('login'));
        $this->assertTrue(password_verify('Clave12345x', $ana->fresh()->password));
    }
}
