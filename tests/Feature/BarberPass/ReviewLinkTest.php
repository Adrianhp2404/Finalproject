<?php

namespace Tests\Feature\BarberPass;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BarberPassHelpers;
use Tests\TestCase;

class ReviewLinkTest extends TestCase
{
    use BarberPassHelpers, RefreshDatabase;

    private function branding(array $extra = []): array
    {
        return [
            'name' => 'Marca', 'bg_color' => '#112233', 'fg_color' => '#ffffff', 'accent_color' => '#C8A165',
            'stamps_required' => 8, 'reward_text' => 'Premio', 'cooldown_hours' => 6, 'referral_bonus' => 1,
            'reminder_days' => 30,
        ] + $extra;
    }

    public function test_button_only_shows_when_link_is_set(): void
    {
        $shop = $this->shop();
        $pass = $this->passFor($shop);

        $this->get("/b/{$shop->slug}")->assertDontSee('Déjanos tu reseña');
        $this->asCardOwner($pass)->get(route('card.show', $pass))->assertDontSee('Déjanos tu reseña');

        $shop->update(['review_url' => 'https://g.page/r/abc123/review']);

        $this->get("/b/{$shop->slug}")->assertSee('Déjanos tu reseña')->assertSee('https://g.page/r/abc123/review', false)
            ->assertSee('rel="noopener noreferrer nofollow"', false);
        $this->asCardOwner($pass)->get(route('card.show', $pass))->assertSee('Déjanos tu reseña');
    }

    public function test_owner_saves_link_and_unsafe_links_are_rejected(): void
    {
        $shop = $this->shop();
        $owner = $this->owner($shop);

        foreach (['http://g.page/r/abc', 'javascript:alert(1)', 'data:text/html,hola', 'https://user:pass@g.page/r/abc', 'https://'.str_repeat('a', 500).'.com'] as $bad) {
            $this->actingAs($owner)->put('/admin/diseno', $this->branding(['review_url' => $bad]))->assertSessionHasErrors('review_url');
        }
        $this->assertNull($shop->fresh()->review_url);

        $this->actingAs($owner)->put('/admin/diseno', $this->branding(['review_url' => 'https://g.page/r/abc123/review']))->assertSessionHasNoErrors();
        $this->assertSame('https://g.page/r/abc123/review', $shop->fresh()->review_url);

        $this->actingAs($owner)->put('/admin/diseno', $this->branding(['review_url' => '']))->assertSessionHasNoErrors();
        $this->assertNull($shop->fresh()->review_url);
    }

    public function test_barber_cannot_change_link(): void
    {
        $shop = $this->shop();
        $this->actingAs($this->barber($shop))->put('/admin/diseno', $this->branding(['review_url' => 'https://g.page/r/x']))->assertForbidden();
        $this->assertNull($shop->fresh()->review_url);
    }
}
