<?php

declare(strict_types=1);

namespace Tests\Unit\Investment;

use Domain\Investment\Growth\GrowthMath;
use Domain\Investment\ValueObjects\CloseReason;
use Domain\Investment\ValueObjects\OpportunityStatus;
use Domain\Investment\ValueObjects\ReportStatus;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class GrowthMathTest extends TestCase
{
    public function test_year_over_year_growth_in_percent(): void
    {
        $this->assertSame(50.0, GrowthMath::yoy(1000, 1500));
        $this->assertSame(-25.0, GrowthMath::yoy(1000, 750));
        $this->assertNull(GrowthMath::yoy(0, 500));
        $this->assertNull(GrowthMath::yoy(null, 500));
        $this->assertNull(GrowthMath::yoy(-100, 500), 'growth off a negative base is meaningless');
    }

    public function test_cagr_over_the_span_of_years(): void
    {
        $this->assertSame(100.0, GrowthMath::cagr(1000, 4000, 2));
        $this->assertSame(10.0, GrowthMath::cagr(1000, 1100, 1));
        $this->assertNull(GrowthMath::cagr(1000, 4000, 0));
        $this->assertNull(GrowthMath::cagr(0, 4000, 2));
        $this->assertNull(GrowthMath::cagr(1000, -5, 2));
    }

    public function test_median(): void
    {
        $this->assertNull(GrowthMath::median([]));
        $this->assertSame(3.0, GrowthMath::median([5, 1, 3]));
        $this->assertSame(2.5, GrowthMath::median([4, 1, 3, 2]));
    }

    public function test_series_growth_uses_consecutive_years_only(): void
    {
        $rows = GrowthMath::series([2022 => 100, 2023 => 150, 2025 => 300]);

        $this->assertSame([2022 => null, 2023 => 50.0, 2025 => null], array_map(fn ($r) => $r['yoy'], $rows));
    }

    public function test_opportunity_transitions(): void
    {
        OpportunityStatus::Draft->assertCanPublish();
        OpportunityStatus::Published->assertCanClose(CloseReason::Funded);
        OpportunityStatus::Draft->assertCanClose(CloseReason::Withdrawn);

        $this->expectException(RuleViolation::class);
        OpportunityStatus::Draft->assertCanClose(CloseReason::Funded);
    }

    public function test_closed_rounds_cannot_be_republished(): void
    {
        $this->assertFalse(OpportunityStatus::Closed->isEditable());
        $this->expectException(RuleViolation::class);
        OpportunityStatus::Closed->assertCanPublish();
    }

    public function test_report_transitions(): void
    {
        ReportStatus::Draft->assertCanSubmit();
        ReportStatus::Submitted->assertCanReview();
        $this->assertTrue(ReportStatus::Draft->isEditedInPlace());
        $this->assertFalse(ReportStatus::Queried->isEditedInPlace());

        $this->expectException(RuleViolation::class);
        ReportStatus::Acknowledged->assertCanReview();
    }
}
