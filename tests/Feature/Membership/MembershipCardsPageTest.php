<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use Database\Seeders\MembershipTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MembershipCardsPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MembershipTierSeeder::class);
    }

    public function test_the_cards_page_renders_a_sample_card_for_every_tier(): void
    {
        $response = $this->get(route('membership.cards'))
            ->assertOk()
            ->assertSee('Institutional/Corporate Partner')
            ->assertSee('Standard Company')
            ->assertSee('Micro/Small Enterprise');

        // A permanent member id, shaped like "UG · 2025 · 000114" — a brand
        // prefix, the four-digit join year, and a zero-padded sequential
        // number — distinct from the "UGM-2026-7KQ4XB" application reference.
        $this->assertMatchesRegularExpression(
            '/UG\s*·\s*\d{4}\s*·\s*\d{6}/u',
            $response->getContent(),
        );
    }

    public function test_each_card_renders_a_uv_inspection_toggle(): void
    {
        $response = $this->get(route('membership.cards'))
            ->assertOk()
            ->assertSee('Inspect Under UV')
            ->assertSee('UV Light On');

        // One UV toggle checkbox per sample card, distinct from the
        // existing flip-to-back checkbox.
        $this->assertSame(
            5,
            substr_count($response->getContent(), 'type="checkbox" id="membership-card-uv-'),
        );
    }

    public function test_the_cards_page_is_linked_from_the_membership_index(): void
    {
        $this->get(route('membership.index'))
            ->assertOk()
            ->assertSee(route('membership.cards'), false);
    }
}
