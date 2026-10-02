<?php

declare(strict_types=1);

namespace Tests\Unit\Governance;

use Carbon\CarbonImmutable;
use Domain\Governance\Exceptions\MotionRuleViolation;
use Domain\Governance\Policies\MotionPolicy;
use Domain\Governance\Policies\VotingPolicy;
use Domain\Governance\ValueObjects\MemberStanding;
use Domain\Governance\ValueObjects\MotionSnapshot;
use Domain\Governance\ValueObjects\MotionStatus;
use PHPUnit\Framework\TestCase;

final class MotionPolicyTest extends TestCase
{
    private CarbonImmutable $now;

    protected function setUp(): void
    {
        $this->now = CarbonImmutable::parse('2026-10-10 12:00:00');
    }

    private function policy(): MotionPolicy
    {
        return new MotionPolicy(new VotingPolicy(3));
    }

    private function member(int $id = 10, int $rank = 2, bool $admin = false, bool $verified = true): MemberStanding
    {
        return new MemberStanding($id, $admin, $rank, $verified, true);
    }

    /** @param array<string, mixed> $o */
    private function motion(array $o = []): MotionSnapshot
    {
        return new MotionSnapshot(
            id: 1,
            createdBy: $o['createdBy'] ?? 99,
            title: 'Motion',
            status: $o['status'] ?? MotionStatus::OPEN,
            kind: $o['kind'] ?? 'decision',
            minTierRank: $o['minTierRank'] ?? 1,
            choices: $o['choices'] ?? ['For', 'Against', 'Abstain'],
            quorum: 1,
            passThreshold: 50.0,
            anonymous: $o['anonymous'] ?? false,
            allowChange: true,
            weighted: false,
            showResults: $o['showResults'] ?? 'after_close',
            opensAt: $o['opensAt'] ?? $this->now->subHour(),
            closesAt: array_key_exists('closesAt', $o) ? $o['closesAt'] : $this->now->addDays(2),
            publishedAt: array_key_exists('publishedAt', $o) ? $o['publishedAt'] : $this->now->subHour(),
            hasVotes: $o['hasVotes'] ?? false,
        );
    }

    public function test_drafts_are_visible_only_to_the_creator_and_staff(): void
    {
        $draft = $this->motion(['status' => MotionStatus::DRAFT, 'createdBy' => 10, 'publishedAt' => null]);

        $this->assertTrue($this->policy()->canView($this->member(10), $draft));
        $this->assertTrue($this->policy()->canView($this->member(11, admin: true), $draft));
        $this->assertFalse($this->policy()->canView($this->member(11), $draft));
    }

    public function test_view_follows_the_minimum_rank_and_hides_never_published_cancellations(): void
    {
        $this->assertTrue($this->policy()->canView($this->member(rank: 2), $this->motion(['minTierRank' => 2])));
        $this->assertFalse($this->policy()->canView($this->member(rank: 1), $this->motion(['minTierRank' => 2])));

        $cancelledUnpublished = $this->motion(['status' => MotionStatus::CANCELLED, 'publishedAt' => null]);
        $this->assertFalse($this->policy()->canView($this->member(), $cancelledUnpublished));
    }

    public function test_edit_and_cancel_depend_on_whether_voting_has_begun(): void
    {
        $creator = $this->member(10);
        $open = $this->motion(['createdBy' => 10]);
        $voted = $this->motion(['createdBy' => 10, 'hasVotes' => true]);

        $this->assertTrue($this->policy()->canEdit($creator, $open));
        $this->assertFalse($this->policy()->canEdit($creator, $voted));
        $this->assertTrue($this->policy()->canCancel($creator, $open));
        $this->assertFalse($this->policy()->canCancel($creator, $voted));
        $this->assertTrue($this->policy()->canCancel($this->member(1, admin: true), $voted));
        $this->assertFalse($this->policy()->canCancel($creator, $this->motion(['createdBy' => 10, 'status' => MotionStatus::PASSED])));
    }

    public function test_voters_are_never_listed_for_anonymous_motions(): void
    {
        $admin = $this->member(1, admin: true);

        $this->assertTrue($this->policy()->canSeeVoters($admin, $this->motion()));
        $this->assertFalse($this->policy()->canSeeVoters($admin, $this->motion(['anonymous' => true])));
        $this->assertFalse($this->policy()->canSeeVoters($this->member(50), $this->motion()));
    }

    public function test_results_are_sealed_until_close_unless_live(): void
    {
        $this->assertFalse($this->policy()->resultsVisible($this->motion()));
        $this->assertTrue($this->policy()->resultsVisible($this->motion(['showResults' => 'live'])));
        $this->assertTrue($this->policy()->resultsVisible($this->motion(['status' => MotionStatus::PASSED])));
    }

    public function test_a_ballot_must_pass_every_rule_in_order(): void
    {
        $policy = $this->policy();
        $voter = $this->member(rank: 2);

        $policy->assertCanCast($voter, $this->motion(['minTierRank' => 2]), 'For', $this->now);

        $this->assertViolation(403, fn () => $policy->assertCanCast($voter, $this->motion(['minTierRank' => 3]), 'For', $this->now));
        $this->assertViolation(409, fn () => $policy->assertCanCast($voter, $this->motion(['opensAt' => $this->now->addHour()]), 'For', $this->now));
        $this->assertViolation(409, fn () => $policy->assertCanCast($voter, $this->motion(['status' => MotionStatus::DRAFT]), 'For', $this->now));
        $this->assertViolation(409, fn () => $policy->assertCanCast($voter, $this->motion(['status' => MotionStatus::CANCELLED]), 'For', $this->now));
        $this->assertViolation(409, fn () => $policy->assertCanCast($voter, $this->motion(['closesAt' => $this->now->subMinute()]), 'For', $this->now));
        $this->assertViolation(422, fn () => $policy->assertCanCast($voter, $this->motion(), 'Maybe', $this->now));
    }

    public function test_the_vote_window_runs_from_one_hour_to_ninety_days(): void
    {
        $policy = $this->policy();

        $policy->assertWindow($this->now, $this->now->addHour());
        $policy->assertWindow($this->now, $this->now->addDays(90));

        $this->assertViolation(422, fn () => $policy->assertWindow($this->now, $this->now->addMinutes(59)));
        $this->assertViolation(422, fn () => $policy->assertWindow($this->now, $this->now->addDays(91)));
        $this->assertViolation(422, fn () => $policy->assertWindow($this->now, null));
    }

    public function test_anonymous_ballots_keep_no_comment_and_weight_follows_tier_only_when_weighted(): void
    {
        $policy = $this->policy();

        $this->assertNull($policy->ballotComment($this->motion(['anonymous' => true]), 'my reasons'));
        $this->assertSame('my reasons', $policy->ballotComment($this->motion(), '  my reasons  '));
        $this->assertNull($policy->ballotComment($this->motion(), '   '));
        $this->assertSame(500, mb_strlen((string) $policy->ballotComment($this->motion(), str_repeat('x', 900))));
        $this->assertSame(1, $policy->ballotWeight($this->motion(), $this->member(rank: 3)));
    }

    public function test_early_close_is_for_staff_on_a_motion_that_is_open_now(): void
    {
        $policy = $this->policy();
        $admin = $this->member(1, admin: true);

        $policy->assertCanCloseEarly($admin, $this->motion(), $this->now);

        $this->assertViolation(403, fn () => $policy->assertCanCloseEarly($this->member(), $this->motion(), $this->now));
        $this->assertViolation(409, fn () => $policy->assertCanCloseEarly($admin, $this->motion(['status' => MotionStatus::DRAFT]), $this->now));
    }

    private function assertViolation(int $status, callable $act): void
    {
        try {
            $act();
        } catch (MotionRuleViolation $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());

            return;
        }

        $this->fail('Expected a MotionRuleViolation.');
    }
}
