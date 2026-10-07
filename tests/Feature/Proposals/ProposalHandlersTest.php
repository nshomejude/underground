<?php

declare(strict_types=1);

namespace Tests\Feature\Proposals;

use App\Models\Motion;
use App\Models\User;
use Application\Governance\Proposals\Commands\CommentOnProposal;
use Application\Governance\Proposals\Commands\CreateProposal;
use Application\Governance\Proposals\Commands\ModerateProposalComment;
use Application\Governance\Proposals\Commands\PromoteProposal;
use Application\Governance\Proposals\Commands\ReportProposalComment;
use Application\Governance\Proposals\Commands\ReviewProposal;
use Application\Governance\Proposals\Commands\SubmitProposal;
use Application\Governance\Proposals\Commands\SupportProposal;
use Application\Governance\Proposals\Commands\UpdateProposal;
use Application\Governance\Proposals\Commands\WithdrawProposalSupport;
use Application\Governance\Proposals\Queries\GetProposal;
use Application\Governance\Proposals\Queries\ListProposalComments;
use Application\Governance\Proposals\Queries\ListProposals;
use Domain\Governance\Proposals\ProposalRuleViolation;
use Domain\Shared\Contracts\CompanyStanding;
use Illuminate\Support\Facades\DB;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;
use Shared\Bus\QueryBus;

final class ProposalHandlersTest extends ProposalTestCase
{
    public function test_a_member_drafts_then_submits_and_the_event_is_recorded(): void
    {
        $author = $this->voter('Author');
        $id = (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload()));

        $this->assertSame('draft', ProposalRecord::query()->findOrFail($id)->status);
        $this->assertSame([], $this->recordedEvents('governance.proposal.submitted.v1'));

        $this->bus()->dispatch(new SubmitProposal($id, $author->id));

        $record = ProposalRecord::query()->findOrFail($id);
        $this->assertSame('submitted', $record->status);
        $this->assertNotNull($record->submitted_at);
        $this->assertSame([['proposal_id' => (string) $id, 'member_id' => $author->id]], array_column($this->recordedEvents('governance.proposal.submitted.v1'), 'payload'));
        $this->assertSame([['name' => 'Fee study', 'url' => 'https://example.org/study.pdf']], $record->attachments);
    }

    public function test_members_not_in_good_standing_cannot_author_support_or_comment(): void
    {
        $outsider = User::factory()->create();
        $this->assertRule(403, fn () => $this->bus()->dispatch(new CreateProposal($outsider->id, $this->payload())));

        $id = $this->submittedProposal();
        $this->assertRule(403, fn () => $this->bus()->dispatch(new SupportProposal($id, $outsider->id)));
        $this->assertRule(403, fn () => $this->bus()->dispatch(new CommentOnProposal($id, $outsider->id, 'Hello')));
    }

    public function test_standing_comes_from_the_company_standing_contract(): void
    {
        $member = $this->voter('Lapsed');
        $this->app->instance(CompanyStanding::class, new class implements CompanyStanding
        {
            public function isInGoodStanding(int $userId): bool
            {
                return false;
            }
        });

        $this->assertRule(403, fn () => $this->bus()->dispatch(new CreateProposal($member->id, $this->payload())));
    }

    public function test_drafts_are_hidden_from_other_members(): void
    {
        $author = $this->voter('Author');
        $other = $this->voter('Other');
        $id = (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload()));
        $queries = $this->app->make(QueryBus::class);

        $this->assertRule(404, fn () => $queries->ask(new GetProposal($id, $other->id)));
        $this->assertRule(404, fn () => $this->bus()->dispatch(new UpdateProposal($id, $other->id, $this->payload())));
        $this->assertSame([], $queries->ask(new ListProposals($other->id))['items']);
        $this->assertCount(1, $queries->ask(new ListProposals($author->id))['items']);
    }

    public function test_only_the_author_edits_and_only_while_editable(): void
    {
        $author = $this->voter('Author');
        $id = (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload()));

        $this->bus()->dispatch(new UpdateProposal($id, $author->id, $this->payload(['title' => 'A sharper title here'])));
        $this->assertSame('A sharper title here', ProposalRecord::query()->findOrFail($id)->title);

        $this->bus()->dispatch(new SubmitProposal($id, $author->id));
        $this->assertRule(409, fn () => $this->bus()->dispatch(new UpdateProposal($id, $author->id, $this->payload())));
        $this->assertRule(403, fn () => $this->bus()->dispatch(new UpdateProposal($id, $this->voter('Other')->id, $this->payload())));
    }

    public function test_support_is_idempotent_and_the_threshold_moves_the_proposal_to_review(): void
    {
        $author = $this->voter('Author');
        $id = $this->submittedProposal($author);
        [$a, $b] = [$this->voter('A'), $this->voter('B')];

        $this->assertRule(409, fn () => $this->bus()->dispatch(new SupportProposal($id, $author->id)));

        $this->assertSame(1, $this->bus()->dispatch(new SupportProposal($id, $a->id)));
        $this->assertSame(1, $this->bus()->dispatch(new SupportProposal($id, $a->id)));
        $this->assertSame('submitted', ProposalRecord::query()->findOrFail($id)->status);

        $this->assertSame(2, $this->bus()->dispatch(new SupportProposal($id, $b->id)));
        $record = ProposalRecord::query()->findOrFail($id);
        $this->assertSame('under_review', $record->status);
        $this->assertSame(2, $record->supporters_count);
        $this->assertSame(2, DB::table('proposal_supports')->where('proposal_id', $id)->count());
        $this->assertCount(2, $this->recordedEvents('governance.proposal.supported.v1'));
        $this->assertCount(1, $this->recordedEvents('governance.proposal.review_requested.v1'));
    }

    public function test_threshold_can_come_from_site_settings(): void
    {
        if (DB::table('site_settings')->count() === 0) {
            DB::table('site_settings')->insert(['site_name' => 'Test', 'site_tagline' => 'T', 'contact_email' => 'a@b.test', 'meta_title' => 'T', 'meta_description' => 'T', 'social_links' => '[]', 'proposal_support_threshold' => 1]);
        } else {
            DB::table('site_settings')->update(['proposal_support_threshold' => 1]);
        }

        $id = $this->submittedProposal();
        $this->support($id, $this->voter('A'));

        $this->assertSame('under_review', ProposalRecord::query()->findOrFail($id)->status);
    }

    public function test_support_can_be_withdrawn_only_while_gathering_support(): void
    {
        $id = $this->submittedProposal();
        $a = $this->voter('A');
        $this->support($id, $a);

        $this->assertSame(0, $this->bus()->dispatch(new WithdrawProposalSupport($id, $a->id)));
        $this->support($id, $a, $this->voter('B'));
        $this->assertRule(409, fn () => $this->bus()->dispatch(new WithdrawProposalSupport($id, $a->id)));
    }

    public function test_comments_thread_one_level_and_moderation_hides_bodies_from_members(): void
    {
        $id = $this->submittedProposal();
        [$a, $b] = [$this->voter('A'), $this->voter('B')];
        $admin = $this->staff();

        $root = (int) $this->bus()->dispatch(new CommentOnProposal($id, $a->id, 'I support this.'));
        $reply = (int) $this->bus()->dispatch(new CommentOnProposal($id, $b->id, 'Why?', $root));
        $nested = (int) $this->bus()->dispatch(new CommentOnProposal($id, $a->id, 'Because.', $reply));
        $this->assertSame($root, (int) DB::table('proposal_comments')->where('id', $nested)->value('parent_id'));

        $this->assertRule(422, fn () => $this->bus()->dispatch(new CommentOnProposal($id, $a->id, '   ')));
        $this->assertRule(409, fn () => $this->bus()->dispatch(new ReportProposalComment($id, $root, $a->id)));
        $this->bus()->dispatch(new ReportProposalComment($id, $root, $b->id, 'Spam'));
        $this->bus()->dispatch(new ReportProposalComment($id, $root, $b->id, 'Spam'));
        $this->assertSame(1, (int) DB::table('proposal_comments')->where('id', $root)->value('reports_count'));

        $this->assertRule(403, fn () => $this->bus()->dispatch(new ModerateProposalComment($id, $root, $a->id, true, 'x')));
        $this->assertRule(422, fn () => $this->bus()->dispatch(new ModerateProposalComment($id, $root, $admin->id, true, '')));
        $this->bus()->dispatch(new ModerateProposalComment($id, $root, $admin->id, true, 'Off topic'));

        $queries = $this->app->make(QueryBus::class);
        $forMember = $queries->ask(new ListProposalComments($id, $b->id))['items'];
        $this->assertTrue($forMember[0]['hidden']);
        $this->assertNull($forMember[0]['body']);
        $this->assertArrayNotHasKey('reports_count', $forMember[0]);
        $this->assertSame('I support this.', $queries->ask(new ListProposalComments($id, $admin->id))['items'][0]['body']);
        $this->assertCount(1, $this->recordedEvents('governance.proposal.comment_hidden.v1'));
        $this->assertTrue(DB::table('proposal_events')->where('proposal_id', $id)->where('action', 'comment_hidden')->exists());
    }

    public function test_enough_reports_hide_a_comment_pending_moderation(): void
    {
        config(['proposals.auto_hide_reports' => 2]);
        $id = $this->submittedProposal();
        $c = (int) $this->bus()->dispatch(new CommentOnProposal($id, $this->voter('A')->id, 'Buy cheap watches'));

        $this->bus()->dispatch(new ReportProposalComment($id, $c, $this->voter('B')->id));
        $this->bus()->dispatch(new ReportProposalComment($id, $c, $this->voter('C')->id));

        $this->assertNotNull(DB::table('proposal_comments')->where('id', $c)->value('hidden_at'));
    }

    public function test_drafts_take_no_comments(): void
    {
        $author = $this->voter('Author');
        $id = (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload()));

        $this->assertRule(409, fn () => $this->bus()->dispatch(new CommentOnProposal($id, $author->id, 'Note to self')));
    }

    public function test_review_needs_staff_and_a_reason_to_refuse_and_writes_an_audit_trail(): void
    {
        $author = $this->voter('Author');
        $id = $this->submittedProposal($author);
        $admin = $this->staff();

        $this->assertRule(403, fn () => $this->bus()->dispatch(new ReviewProposal($id, $author->id, 'accept')));
        $this->assertRule(422, fn () => $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'reject')));
        $this->assertRule(422, fn () => $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'bogus')));

        $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'needs_changes', 'Cite the regulation.'));
        $record = ProposalRecord::query()->findOrFail($id);
        $this->assertSame('needs_changes', $record->status);
        $this->assertSame('Cite the regulation.', $record->review_note);
        $this->assertSame($admin->id, (int) $record->reviewer_id);
        $event = $this->recordedEvents('governance.proposal.reviewed.v1')[0];
        $this->assertSame('needs_changes', $event['payload']['decision']);
        $this->assertSame((string) $admin->id, $event['actor_id']);

        // The author revises and resubmits.
        $this->bus()->dispatch(new UpdateProposal($id, $author->id, $this->payload(['rationale' => 'Regulation 12/2024 allows it.']), submit: true));
        $this->assertSame('submitted', ProposalRecord::query()->findOrFail($id)->status);
        $this->assertTrue(DB::table('proposal_events')->where('proposal_id', $id)->where('action', 'reviewed:needs_changes')->exists());
    }

    public function test_promotion_creates_a_motion_through_the_motion_path_and_links_it(): void
    {
        $author = $this->voter('Author');
        $id = $this->submittedProposal($author);
        $admin = $this->staff();

        $this->assertRule(409, fn () => $this->bus()->dispatch(new PromoteProposal($id, $admin->id)));
        $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'accept'));
        $this->assertRule(403, fn () => $this->bus()->dispatch(new PromoteProposal($id, $author->id)));

        $motionId = (int) $this->bus()->dispatch(new PromoteProposal($id, $admin->id, ['quorum' => 25, 'min_tier_rank' => 2]));

        $motion = Motion::query()->findOrFail($motionId);
        $this->assertSame('Lower port handling fees for SMEs', $motion->title);
        $this->assertSame(Motion::DRAFT, $motion->status);
        $this->assertSame(25, (int) $motion->quorum);
        $this->assertSame(2, (int) $motion->min_tier_rank);
        $this->assertSame('decision', $motion->kind);
        $this->assertSame($admin->id, (int) $motion->created_by);
        $this->assertStringContainsString("member proposal #{$id}", (string) $motion->body);

        $record = ProposalRecord::query()->findOrFail($id);
        $this->assertSame('promoted', $record->status);
        $this->assertSame($motionId, (int) $record->motion_id);
        $this->assertSame([['proposal_id' => (string) $id, 'motion_id' => (string) $motionId, 'member_id' => $author->id]], array_column($this->recordedEvents('governance.proposal.promoted.v1'), 'payload'));

        $this->assertRule(409, fn () => $this->bus()->dispatch(new PromoteProposal($id, $admin->id)));
    }

    public function test_promotion_can_publish_the_motion_with_default_quorum_and_tier(): void
    {
        config(['proposals.motion_defaults.quorum' => 7]);
        $id = $this->submittedProposal();
        $admin = $this->staff();
        $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'accept'));

        $motionId = (int) $this->bus()->dispatch(new PromoteProposal($id, $admin->id, publish: true));

        $motion = Motion::query()->findOrFail($motionId);
        $this->assertSame(Motion::OPEN, $motion->status);
        $this->assertSame(7, (int) $motion->quorum);
        $this->assertSame(1, (int) $motion->min_tier_rank);
        $this->assertCount(1, $this->recordedEvents('governance.motion.opened.v1'));
    }

    public function test_listing_filters_and_searches(): void
    {
        $author = $this->voter('Author');
        $this->bus()->dispatch(new CreateProposal($author->id, $this->payload(), submit: true));
        $this->bus()->dispatch(new CreateProposal($author->id, $this->payload(['title' => 'Statute amendment on board terms', 'category' => 'statute']), submit: true));
        $viewer = $this->voter('Viewer');
        $queries = $this->app->make(QueryBus::class);

        $this->assertCount(2, $queries->ask(new ListProposals($viewer->id))['items']);
        $this->assertSame('Statute amendment on board terms', $queries->ask(new ListProposals($viewer->id, ['category' => 'statute']))['items'][0]['title']);
        $this->assertCount(1, $queries->ask(new ListProposals($viewer->id, ['q' => 'BOARD terms']))['items']);
        $this->assertCount(0, $queries->ask(new ListProposals($viewer->id, ['mine' => true]))['items']);
        $page = $queries->ask(new ListProposals($viewer->id, [], 1));
        $this->assertTrue($page['hasMore']);
    }

    private function assertRule(int $status, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a rule violation');
        } catch (ProposalRuleViolation $e) {
            $this->assertSame($status, $e->status(), $e->getMessage());
        }
    }
}
