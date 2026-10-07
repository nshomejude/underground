<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use Domain\Shared\ValueObjects\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Infrastructure\Persistence\Eloquent\Models\MembershipTierRecord;
use Infrastructure\Persistence\Eloquent\Repositories\EloquentMembershipTierRepository;
use Tests\TestCase;

final class EloquentMembershipTierRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_returns_tiers_ordered_by_position(): void
    {
        MembershipTierRecord::query()->create([
            'slug' => 'standard-company',
            'name' => 'Standard Company',
            'audience' => 'Principals and family offices.',
            'icon' => 'gem',
            'position' => 2,
        ]);

        MembershipTierRecord::query()->create([
            'slug' => 'institutional-partner',
            'name' => 'Institutional/Corporate Partner',
            'audience' => 'Governments and sovereign funds.',
            'icon' => 'landmark',
            'position' => 1,
        ]);

        $repository = new EloquentMembershipTierRepository;

        $tiers = $repository->all();

        $this->assertCount(2, $tiers);
        $this->assertSame('institutional-partner', $tiers[0]->slug->value);
        $this->assertSame('standard-company', $tiers[1]->slug->value);
    }

    public function test_find_by_slug_returns_a_matching_tier(): void
    {
        MembershipTierRecord::query()->create([
            'slug' => 'micro-small-enterprise',
            'name' => 'Micro/Small Enterprise',
            'audience' => 'Corporations and institutions.',
            'icon' => 'building-2',
            'position' => 3,
        ]);

        $repository = new EloquentMembershipTierRepository;

        $tier = $repository->findBySlug(Slug::fromString('micro-small-enterprise'));

        $this->assertNotNull($tier);
        $this->assertSame('Micro/Small Enterprise', $tier->name);
    }

    public function test_find_by_slug_returns_null_when_missing(): void
    {
        $repository = new EloquentMembershipTierRepository;

        $this->assertNull($repository->findBySlug(Slug::fromString('does-not-exist')));
    }
}
