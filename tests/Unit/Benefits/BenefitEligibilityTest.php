<?php

declare(strict_types=1);

namespace Tests\Unit\Benefits;

use DateTimeImmutable;
use Domain\Benefits\BenefitEligibility;
use Domain\Benefits\BenefitStatus;
use Domain\Benefits\BenefitTerms;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BenefitEligibilityTest extends TestCase
{
    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-10-08 12:00:00');
    }

    /** @return array<string, array{0: BenefitTerms, 1: int, 2: bool, 3: int, 4: ?string}> */
    public static function matrix(): array
    {
        $open = new BenefitTerms(BenefitStatus::Published);

        return [
            'eligible' => [$open, 1, true, 0, null],
            'not a member' => [$open, 0, true, 0, 'not_member'],
            'draft' => [new BenefitTerms(BenefitStatus::Draft), 3, true, 0, 'not_available'],
            'paused' => [new BenefitTerms(BenefitStatus::Paused), 3, true, 0, 'not_available'],
            'not started' => [new BenefitTerms(BenefitStatus::Published, startsAt: new DateTimeImmutable('2026-10-09')), 3, true, 0, 'not_available'],
            'ended' => [new BenefitTerms(BenefitStatus::Published, endsAt: new DateTimeImmutable('2026-10-08 11:59:59')), 3, true, 0, 'not_available'],
            'tier too low' => [new BenefitTerms(BenefitStatus::Published, minTierRank: 2), 1, true, 0, 'tier'],
            'tier exactly' => [new BenefitTerms(BenefitStatus::Published, minTierRank: 2), 2, true, 0, null],
            'lapsed standing' => [$open, 3, false, 0, 'standing'],
            'standing not required' => [new BenefitTerms(BenefitStatus::Published, requiresGoodStanding: false), 1, false, 0, null],
            'member cap reached' => [new BenefitTerms(BenefitStatus::Published, perMemberLimit: 1), 1, true, 1, 'member_limit'],
            'member cap not reached' => [new BenefitTerms(BenefitStatus::Published, perMemberLimit: 2), 1, true, 1, null],
            'sold out' => [new BenefitTerms(BenefitStatus::Published, totalLimit: 5, claimedCount: 5), 1, true, 0, 'sold_out'],
            'last one' => [new BenefitTerms(BenefitStatus::Published, totalLimit: 5, claimedCount: 4), 1, true, 0, null],
        ];
    }

    #[DataProvider('matrix')]
    public function test_eligibility_matrix(BenefitTerms $terms, int $rank, bool $standing, int $claimed, ?string $reason): void
    {
        $result = (new BenefitEligibility)->assess($terms, $rank, $standing, $claimed, $this->now());

        $this->assertSame($reason === null, $result->eligible);
        $this->assertSame($reason, $result->reason);
    }

    public function test_remaining_is_null_without_a_cap(): void
    {
        $this->assertNull((new BenefitTerms(BenefitStatus::Published))->remaining());
        $this->assertSame(0, (new BenefitTerms(BenefitStatus::Published, totalLimit: 2, claimedCount: 3))->remaining());
    }
}
