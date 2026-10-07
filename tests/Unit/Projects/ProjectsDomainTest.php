<?php

declare(strict_types=1);

namespace Tests\Unit\Projects;

use Domain\Projects\FundingProgress;
use Domain\Projects\KpiProgress;
use Domain\Projects\ProjectStatus;
use Domain\Shared\Exceptions\RuleViolation;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ProjectsDomainTest extends TestCase
{
    public function test_lifecycle_follows_the_allowed_transitions(): void
    {
        $this->assertTrue(ProjectStatus::Draft->canTransitionTo(ProjectStatus::Fundraising));
        $this->assertTrue(ProjectStatus::Fundraising->canTransitionTo(ProjectStatus::Funded));
        $this->assertTrue(ProjectStatus::Funded->canTransitionTo(ProjectStatus::InProgress));
        $this->assertTrue(ProjectStatus::InProgress->canTransitionTo(ProjectStatus::Completed));
        $this->assertTrue(ProjectStatus::InProgress->canTransitionTo(ProjectStatus::Cancelled));
        $this->assertFalse(ProjectStatus::Draft->canTransitionTo(ProjectStatus::Completed));
        $this->assertFalse(ProjectStatus::Completed->canTransitionTo(ProjectStatus::Cancelled));
        $this->assertSame([], ProjectStatus::Cancelled->next());
    }

    public function test_an_illegal_transition_is_a_conflict(): void
    {
        try {
            ProjectStatus::Completed->assertCanTransitionTo(ProjectStatus::Fundraising);
            $this->fail('Expected a rule violation.');
        } catch (RuleViolation $e) {
            $this->assertSame(409, $e->status());
        }
    }

    public function test_only_live_projects_accept_contributions(): void
    {
        $this->assertFalse(ProjectStatus::Draft->acceptsContributions());
        $this->assertTrue(ProjectStatus::Fundraising->acceptsContributions());
        $this->assertFalse(ProjectStatus::Completed->acceptsContributions());
        $this->assertFalse(ProjectStatus::Cancelled->acceptsContributions());
    }

    public function test_funding_figures_are_derived(): void
    {
        $f = new FundingProgress(goalMinor: 1_000_000, raisedMinor: 250_000, spentMinor: 100_000);

        $this->assertSame(750_000, $f->remainingMinor());
        $this->assertSame(25, $f->percent());
        $this->assertSame(150_000, $f->balanceMinor());
        $this->assertFalse($f->goalReached());
        $this->assertSame('XAF', $f->toArray()['currency']);
    }

    public function test_overfunding_caps_percent_and_remaining(): void
    {
        $f = new FundingProgress(1000, 1500);

        $this->assertSame(100, $f->percent());
        $this->assertSame(0, $f->remainingMinor());
        $this->assertTrue($f->goalReached());
    }

    public function test_no_goal_means_zero_percent(): void
    {
        $this->assertSame(0, (new FundingProgress(null, 5000))->percent());
        $this->assertFalse((new FundingProgress(0, 5000))->goalReached());
    }

    public function test_negative_amounts_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FundingProgress(100, -1);
    }

    public function test_kpi_progress_from_baseline_to_target(): void
    {
        $this->assertSame(50, KpiProgress::percent(0, 200, 100));
        $this->assertSame(0, KpiProgress::percent(10, 20, 5));
        $this->assertSame(100, KpiProgress::percent(10, 20, 30));
        $this->assertSame(50, KpiProgress::percent(100, 50, 75)); // decreasing target
    }
}
