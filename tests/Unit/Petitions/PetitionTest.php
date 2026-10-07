<?php

declare(strict_types=1);

namespace Tests\Unit\Petitions;

use DateTimeImmutable;
use Domain\Petitions\Petition;
use Domain\Petitions\PetitionOutcome;
use Domain\Petitions\PetitionStatus;
use Domain\Shared\Exceptions\RuleViolation;
use PHPUnit\Framework\TestCase;

final class PetitionTest extends TestCase
{
    private function petition(PetitionStatus $status = PetitionStatus::Draft, int $goal = 2, string $closes = '+10 days', int $signatures = 0, ?PetitionOutcome $outcome = null): Petition
    {
        return new Petition(1, 7, $status, $goal, new DateTimeImmutable($closes), $signatures, $outcome);
    }

    public function test_moderation_opens_or_rejects_a_draft_only(): void
    {
        $p = $this->petition();
        $p->approve(new DateTimeImmutable);
        $this->assertSame(PetitionStatus::Open, $p->status());

        $this->expectException(RuleViolation::class);
        $p->reject();
    }

    public function test_a_draft_past_its_deadline_cannot_be_approved(): void
    {
        $this->expectException(RuleViolation::class);
        $this->petition(closes: '-1 hour')->approve(new DateTimeImmutable);
    }

    public function test_signing_needs_an_open_petition_before_its_deadline(): void
    {
        $open = $this->petition(PetitionStatus::Open);
        $open->recordSignature(new DateTimeImmutable);
        $this->assertSame(1, $open->signatures());

        $this->expectException(RuleViolation::class);
        $this->petition(PetitionStatus::Open, closes: '-1 minute')->recordSignature(new DateTimeImmutable);
    }

    public function test_draft_petitions_cannot_be_signed(): void
    {
        $this->expectException(RuleViolation::class);
        $this->petition()->assertSignable(new DateTimeImmutable);
    }

    public function test_closing_decides_the_outcome_against_the_goal(): void
    {
        $reached = $this->petition(PetitionStatus::Open, goal: 2, signatures: 2);
        $this->assertSame(PetitionOutcome::Succeeded, $reached->close());
        $this->assertTrue($reached->isCertifiable());

        $missed = $this->petition(PetitionStatus::Open, goal: 3, signatures: 2);
        $this->assertSame(PetitionOutcome::Failed, $missed->close());
        $this->assertFalse($missed->isCertifiable());
    }

    public function test_only_a_successful_closed_petition_can_be_delivered(): void
    {
        $ok = $this->petition(PetitionStatus::Closed, outcome: PetitionOutcome::Succeeded);
        $ok->deliver();
        $this->assertSame(PetitionStatus::Delivered, $ok->status());
        $this->assertTrue($ok->isCertifiable());

        $this->expectException(RuleViolation::class);
        $this->petition(PetitionStatus::Closed, outcome: PetitionOutcome::Failed)->deliver();
    }

    public function test_is_due_only_when_open_and_past_deadline(): void
    {
        $now = new DateTimeImmutable;
        $this->assertTrue($this->petition(PetitionStatus::Open, closes: '-1 minute')->isDue($now));
        $this->assertFalse($this->petition(PetitionStatus::Open)->isDue($now));
        $this->assertFalse($this->petition(PetitionStatus::Draft, closes: '-1 minute')->isDue($now));
    }

    public function test_goal_and_deadline_are_validated(): void
    {
        $now = new DateTimeImmutable;
        Petition::assertValidGoalAndDeadline(10, $now->modify('+5 days'), $now);

        foreach ([[0, '+5 days'], [10, '+2 hours'], [10, '+2 years']] as [$goal, $closes]) {
            try {
                Petition::assertValidGoalAndDeadline($goal, $now->modify($closes), $now);
                $this->fail("Expected a violation for {$goal} / {$closes}");
            } catch (RuleViolation $e) {
                $this->assertNotNull($e->field());
            }
        }
    }
}
