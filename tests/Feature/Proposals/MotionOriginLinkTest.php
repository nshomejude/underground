<?php

declare(strict_types=1);

namespace Tests\Feature\Proposals;

use App\Models\Motion;
use Application\Governance\Proposals\Commands\PromoteProposal;
use Application\Governance\Proposals\Commands\ReviewProposal;
use Infrastructure\Governance\Proposals\Models\ProposalRecord;

final class MotionOriginLinkTest extends ProposalTestCase
{
    public function test_motion_pages_link_back_to_the_originating_proposal(): void
    {
        $id = $this->submittedProposal();
        $admin = $this->staff();
        $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'accept'));
        $motionId = (int) $this->bus()->dispatch(new PromoteProposal($id, $admin->id, publish: true));
        $title = (string) ProposalRecord::query()->findOrFail($id)->title;

        $this->actingAs($admin)->get(route('admin.motions.show', $motionId))->assertOk()
            ->assertSee('href="'.route('admin.proposals.show', $id).'"', false)
            ->assertSee($title);

        $this->actingAs($this->voter('Reader'))->get(route('votes.show', $motionId))->assertOk()
            ->assertSee('href="'.route('proposals.show', $id).'"', false);
    }

    public function test_motions_created_directly_show_no_origin_link(): void
    {
        $id = $this->submittedProposal();
        $admin = $this->staff();
        $this->bus()->dispatch(new ReviewProposal($id, $admin->id, 'accept'));
        $this->bus()->dispatch(new PromoteProposal($id, $admin->id, publish: true));
        $other = Motion::query()->latest('id')->firstOrFail()->replicate(['id']);
        $other->title = 'Direct motion';
        $other->save();

        $this->actingAs($admin)->get(route('admin.motions.show', $other->id))->assertOk()
            ->assertDontSee('data-origin-proposal', false);
    }
}
