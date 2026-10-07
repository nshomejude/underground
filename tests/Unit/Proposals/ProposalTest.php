<?php

declare(strict_types=1);

namespace Tests\Unit\Proposals;

use Domain\Governance\Proposals\Events\ProposalEvent;
use Domain\Governance\Proposals\Proposal;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Domain\Governance\Proposals\ProposalStatus;
use Domain\Governance\Proposals\ReviewDecision;
use PHPUnit\Framework\TestCase;

final class ProposalTest extends TestCase
{
    private function proposal(ProposalStatus $status, int $author = 1, ?int $motion = null): Proposal
    {
        return new Proposal(10, $author, $status, 0, $motion);
    }

    public function test_drafts_are_private_to_author_and_staff(): void
    {
        $draft = $this->proposal(ProposalStatus::Draft);

        $this->assertTrue($draft->isVisibleTo(1, false));
        $this->assertTrue($draft->isVisibleTo(2, true));
        $this->assertFalse($draft->isVisibleTo(2, false));
        $this->assertTrue($this->proposal(ProposalStatus::Submitted)->isVisibleTo(2, false));
    }

    public function test_only_the_author_edits_and_only_drafts_or_sent_back_proposals(): void
    {
        $this->proposal(ProposalStatus::Draft)->assertCanEdit(1);
        $this->proposal(ProposalStatus::NeedsChanges)->assertCanSubmit(1);

        $this->assertViolation(403, fn () => $this->proposal(ProposalStatus::Draft)->assertCanEdit(2));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Submitted)->assertCanEdit(1));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Promoted)->assertCanSubmit(1));
    }

    public function test_support_rules(): void
    {
        $this->proposal(ProposalStatus::Submitted)->assertCanSupport(2);
        $this->proposal(ProposalStatus::UnderReview)->assertCanSupport(2);

        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Submitted)->assertCanSupport(1));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Draft)->assertCanSupport(2));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Rejected)->assertCanSupport(2));
    }

    public function test_threshold_moves_only_submitted_proposals_to_review(): void
    {
        $this->assertFalse($this->proposal(ProposalStatus::Submitted)->shouldMoveToReview(2, 3));
        $this->assertTrue($this->proposal(ProposalStatus::Submitted)->shouldMoveToReview(3, 3));
        $this->assertFalse($this->proposal(ProposalStatus::UnderReview)->shouldMoveToReview(9, 3));
        $this->assertTrue($this->proposal(ProposalStatus::Submitted)->shouldMoveToReview(1, 0), 'threshold is at least one');
    }

    public function test_review_transitions_and_reasons(): void
    {
        $submitted = $this->proposal(ProposalStatus::Submitted);

        $this->assertSame(ProposalStatus::UnderReview, $submitted->review(ReviewDecision::StartReview, null));
        $this->assertSame(ProposalStatus::AcceptedForVote, $submitted->review(ReviewDecision::Accept, null));
        $this->assertSame(ProposalStatus::Rejected, $this->proposal(ProposalStatus::UnderReview)->review(ReviewDecision::Reject, 'Out of scope'));
        $this->assertSame(ProposalStatus::NeedsChanges, $this->proposal(ProposalStatus::UnderReview)->review(ReviewDecision::NeedsChanges, 'Cite the law'));

        $this->assertViolation(422, fn () => $submitted->review(ReviewDecision::Reject, '  '));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::UnderReview)->review(ReviewDecision::StartReview, null));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Draft)->review(ReviewDecision::Accept, null));
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::Rejected)->review(ReviewDecision::Accept, null));
    }

    public function test_only_accepted_unlinked_proposals_can_be_promoted(): void
    {
        $this->proposal(ProposalStatus::AcceptedForVote)->assertCanPromote();

        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::UnderReview)->assertCanPromote());
        $this->assertViolation(409, fn () => $this->proposal(ProposalStatus::AcceptedForVote, motion: 5)->assertCanPromote());
    }

    public function test_events_are_versioned_and_carry_the_contract_payload(): void
    {
        $submitted = ProposalEvent::submitted(7, 3);
        $this->assertSame('governance.proposal.submitted.v1', $submitted->type());
        $this->assertSame(['proposal_id' => '7', 'member_id' => 3], $submitted->payload());
        $this->assertSame('proposal', $submitted->aggregateType());

        $promoted = ProposalEvent::promoted(7, 9, 3, 1);
        $this->assertSame('governance.proposal.promoted.v1', $promoted->type());
        $this->assertSame('9', $promoted->payload()['motion_id']);
        $this->assertSame('7', $promoted->payload()['proposal_id']);
    }

    private function assertViolation(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a ProposalRuleViolation');
        } catch (ProposalRuleViolation $e) {
            $this->assertSame($status, $e->status());
        }
    }
}
