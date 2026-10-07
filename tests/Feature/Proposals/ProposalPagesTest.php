<?php

declare(strict_types=1);

namespace Tests\Feature\Proposals;

use App\Models\Motion;
use Application\Governance\Proposals\Commands\CommentOnProposal;
use Application\Governance\Proposals\Commands\CreateProposal;
use Application\Governance\Proposals\Commands\ReviewProposal;
use Illuminate\Support\Facades\DB;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final class ProposalPagesTest extends ProposalTestCase
{
    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('proposals.index'))->assertRedirect(route('login'));
        $this->get(route('admin.proposals.index'))->assertRedirect(route('login'));
    }

    public function test_a_member_creates_submits_and_views_a_proposal(): void
    {
        $author = $this->voter('Author');

        $this->actingAs($author)->get(route('proposals.create'))->assertOk()->assertSee('Suggest a policy change');

        $this->actingAs($author)->post(route('proposals.store'), $this->payload(['attachments' => [['name' => '', 'url' => '']], 'submit' => '1']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $proposal = ProposalRecord::query()->firstOrFail();
        $this->assertSame('submitted', $proposal->status);

        $this->actingAs($author)->get(route('proposals.index', ['q' => 'port']))->assertOk()->assertSee('Lower port handling fees for SMEs');
        $this->actingAs($author)->get(route('proposals.show', $proposal->id))->assertOk()->assertSee('The proposed change')->assertDontSee('Co-sign</button>', false);
    }

    public function test_members_co_sign_comment_and_report(): void
    {
        $id = $this->submittedProposal();
        $member = $this->voter('Member');

        $this->actingAs($member)->get(route('proposals.show', $id))->assertOk()->assertSee('Co-sign');
        $this->actingAs($member)->post(route('proposals.support', $id))->assertRedirect(route('proposals.show', $id));
        $this->assertSame(1, ProposalRecord::query()->findOrFail($id)->supporters_count);

        $this->actingAs($member)->post(route('proposals.comments.store', $id), ['body' => 'Agreed, fees are too high.'])->assertSessionHasNoErrors();
        $this->actingAs($member)->get(route('proposals.show', $id))->assertSee('Agreed, fees are too high.');

        $other = $this->voter('Other');
        $comment = (int) DB::table('proposal_comments')->value('id');
        $this->actingAs($other)->post(route('proposals.comments.report', [$id, $comment]), ['reason' => 'rude'])->assertSessionHasNoErrors();

        // Rule failures go back with a message rather than a 500.
        $this->actingAs($member)->delete(route('proposals.support.destroy', $id))->assertSessionHasNoErrors();
        $this->actingAs($member)->post(route('proposals.comments.store', $id), ['body' => ''])->assertSessionHasErrors('body');
    }

    public function test_another_members_draft_is_a_404_page(): void
    {
        $author = $this->voter('Author');
        $id = (int) $this->bus()->dispatch(new CreateProposal($author->id, $this->payload()));

        $this->actingAs($this->voter('Other'))->get(route('proposals.show', $id))->assertNotFound();
        $this->actingAs($this->voter('Other2'))->get(route('proposals.edit', $id))->assertNotFound();
        $this->actingAs($author)->get(route('proposals.edit', $id))->assertOk();
    }

    public function test_non_admins_cannot_reach_the_review_queue(): void
    {
        $this->actingAs($this->voter())->get(route('admin.proposals.index'))->assertForbidden();
    }

    public function test_the_secretariat_reviews_promotes_and_moderates(): void
    {
        $id = $this->submittedProposal();
        $admin = $this->staff();
        $comment = (int) $this->bus()->dispatch(new CommentOnProposal($id, $this->voter('C')->id, 'Off-topic advert'));

        $this->actingAs($admin)->get(route('admin.proposals.index'))->assertOk()->assertSee('Lower port handling fees for SMEs');
        $this->actingAs($admin)->get(route('admin.proposals.show', $id))->assertOk()->assertSee('Record decision');

        $this->actingAs($admin)->post(route('admin.proposals.review', $id), ['decision' => 'reject'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.proposals.review', $id), ['decision' => 'accept', 'reason' => 'Good fit.'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.proposals.show', $id));

        $this->actingAs($admin)->post(route('admin.proposals.comments.moderate', [$id, $comment]), ['action' => 'hide', 'reason' => 'Advertising'])->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('proposal_comments')->where('id', $comment)->value('hidden_at'));

        $response = $this->actingAs($admin)->post(route('admin.proposals.promote', $id), [
            'closes_at' => now()->addDays(10)->format('Y-m-d\TH:i'), 'quorum' => 12, 'min_tier_rank' => 1, 'publish' => '1',
        ])->assertSessionHasNoErrors();

        $motion = Motion::query()->firstOrFail();
        $response->assertRedirect(route('admin.motions.show', $motion->id));
        $this->assertSame(Motion::OPEN, $motion->status);
        $this->assertSame($motion->id, (int) ProposalRecord::query()->findOrFail($id)->motion_id);

        $this->actingAs($admin)->get(route('admin.proposals.show', $id))->assertOk()->assertSee("Motion #{$motion->id}");
    }

    public function test_the_author_sees_the_review_note_and_link_to_the_vote(): void
    {
        $author = $this->voter('Author');
        $id = $this->submittedProposal($author);
        $this->bus()->dispatch(new ReviewProposal($id, $this->staff()->id, 'needs_changes', 'Please cite the decree.'));

        $this->actingAs($author)->get(route('proposals.show', $id))->assertOk()->assertSee('Please cite the decree.')->assertSee('Edit');
    }
}
