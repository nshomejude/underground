<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Models\User;
use Infrastructure\Projects\Listeners\ConfirmProjectContributionOnPayment;
use Infrastructure\Projects\Models\ProjectContribution;
use Shared\Events\OutboxEventPublished;
use Shared\Outbox\StoredEvent;

final class ContributionFlowTest extends ProjectsTestCase
{
    public function test_contributing_dispatches_initiate_payment_and_redirects_to_the_payment_page(): void
    {
        $project = $this->project();

        $response = $this->post('/projects/'.$project->slug.'/contribute', [
            'amount_minor' => 5000, 'msisdn' => '+237677000000', 'channel' => 'mtn_momo', 'anonymous' => '1',
        ]);

        $this->assertCount(1, $this->initiated);
        $cmd = $this->initiated[0];
        $this->assertSame('project_contribution', $cmd->purpose);
        $this->assertSame('project', $cmd->payableType);
        $this->assertSame((string) $project->id, $cmd->payableId);
        $this->assertSame(5000, $cmd->amountMinor);
        $this->assertSame('XAF', $cmd->currency);
        $this->assertNull($cmd->payerUserId);

        $contribution = ProjectContribution::query()->sole();
        $response->assertRedirect(url('/payments/'.$contribution->intent_id));
        $this->assertSame('pending', $contribution->status);
        $this->assertSame(0, (int) $project->fresh()->raised_minor);
    }

    public function test_guests_must_sign_in_above_the_guest_amount_threshold(): void
    {
        config(['projects.guest_max_contribution_minor' => 25_000]);
        $project = $this->project();

        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 30_000, 'msisdn' => '677000000', 'anonymous' => '1'])
            ->assertSessionHasErrors('amount_minor');
        $this->assertSame([], $this->initiated);

        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 25_000, 'msisdn' => '677000000', 'anonymous' => '1'])->assertRedirect();
        $this->assertCount(1, $this->initiated);

        // A signed-in member may give more.
        $this->actingAs(User::factory()->create())->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 30_000, 'msisdn' => '677000000', 'anonymous' => '1'])
            ->assertRedirect();
        $this->assertCount(2, $this->initiated);
    }

    public function test_guest_contributions_are_rate_limited_per_ip(): void
    {
        config(['projects.guest_contributions_per_hour' => 2]);
        $project = $this->project();
        $body = fn (int $i) => ['amount_minor' => 5000, 'msisdn' => '67700000'.$i, 'anonymous' => '1'];

        $this->post('/projects/'.$project->slug.'/contribute', $body(1))->assertRedirect();
        $this->post('/projects/'.$project->slug.'/contribute', $body(2))->assertRedirect();
        $this->post('/projects/'.$project->slug.'/contribute', $body(3))->assertStatus(429);
        $this->assertCount(2, $this->initiated);
    }

    public function test_a_guest_idempotency_key_is_scoped_to_the_session(): void
    {
        $project = $this->project();

        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 5000, 'msisdn' => '677000000', 'anonymous' => '1'], ['Idempotency-Key' => 'guest-key']);

        $this->assertCount(1, $this->initiated);
        $this->assertMatchesRegularExpression('/proj:s:[^:]+:guest-key$/', $this->initiated[0]->idempotencyKey);
    }

    public function test_a_succeeded_payment_confirms_the_contribution_and_raises_the_total(): void
    {
        $project = $this->project();
        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 5000, 'msisdn' => '677000000', 'display_name' => 'Ets Ngono']);
        $intent = ProjectContribution::query()->sole()->intent_id;

        $this->paymentSucceeded($intent, $project->id, 5000);

        $c = ProjectContribution::query()->sole();
        $this->assertSame('confirmed', $c->status);
        $this->assertSame(5000, (int) $project->fresh()->raised_minor);
        $this->assertSame(5000, $project->fresh()->funding()->raisedMinor);

        $events = $this->outbox('projects.contribution.confirmed.v1');
        $this->assertCount(1, $events);
        $this->assertSame((string) $c->id, $events[0]['contribution_id']);
        $this->assertSame($project->id, $events[0]['project_id']);
        $this->assertSame(5000, $events[0]['amount_minor']);
        $this->assertSame('XAF', $events[0]['currency']);
        $this->assertSame($intent, $events[0]['intent_id']);
        $this->assertArrayHasKey('confirmed_at', $events[0]);
        $this->assertArrayHasKey('member_id', $events[0]);
    }

    public function test_duplicate_payment_events_do_not_double_count(): void
    {
        $project = $this->project();
        $this->paymentSucceeded('INTENT1', $project->id, 7000, uuid: 'aaaaaaaa-0000-0000-0000-000000000001');
        $this->paymentSucceeded('INTENT1', $project->id, 7000, uuid: 'aaaaaaaa-0000-0000-0000-000000000001'); // same event re-delivered
        $this->paymentSucceeded('INTENT1', $project->id, 7000); // a second event for the same intent

        $this->assertSame(1, ProjectContribution::query()->count());
        $this->assertSame(7000, (int) $project->fresh()->raised_minor);
        $this->assertCount(1, $this->outbox('projects.contribution.confirmed.v1'));
    }

    public function test_raised_is_the_sum_of_confirmed_contributions_only(): void
    {
        $project = $this->project();
        $this->paymentSucceeded('A', $project->id, 1000);
        $this->paymentSucceeded('B', $project->id, 2500);
        ProjectContribution::query()->create(['project_id' => $project->id, 'intent_id' => 'C', 'amount_minor' => 9999, 'status' => 'pending']);
        $this->paymentSucceeded('D', $project->id, 400, type: 'payments.payment.failed.v1');

        $sum = (int) ProjectContribution::query()->where('status', 'confirmed')->sum('amount_minor');
        $this->assertSame(3500, $sum);
        $this->assertSame($sum, $project->fresh()->funding()->raisedMinor);
        $this->assertSame($sum, (int) $project->fresh()->raised_minor);
    }

    public function test_failed_payment_marks_the_pending_contribution_failed(): void
    {
        $project = $this->project();
        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 5000, 'msisdn' => '677000000', 'anonymous' => '1']);
        $intent = ProjectContribution::query()->sole()->intent_id;

        $this->paymentSucceeded($intent, $project->id, 5000, type: 'payments.payment.failed.v1');

        $this->assertSame('failed', ProjectContribution::query()->sole()->status);
        $this->assertSame(0, (int) $project->fresh()->raised_minor);
    }

    public function test_other_payment_purposes_are_ignored(): void
    {
        $project = $this->project();
        $event = new StoredEvent('u-1', 'payments.payment.succeeded.v1', 1, 'payment_intent', 'X', null, [
            'intent_id' => 'X', 'purpose' => 'dues', 'payable_type' => 'dues_invoice', 'payable_id' => (string) $project->id, 'amount_minor' => 100, 'currency' => 'XAF',
        ], new \DateTimeImmutable);
        $this->app->make(ConfirmProjectContributionOnPayment::class)->handle(new OutboxEventPublished($event));

        $this->assertSame(0, ProjectContribution::query()->count());
    }

    public function test_reaching_the_goal_moves_a_fundraising_project_to_funded(): void
    {
        $project = $this->project(['funding_goal_minor' => 10_000]);

        $this->paymentSucceeded('G1', $project->id, 6000);
        $this->assertSame('fundraising', $project->fresh()->status->value);

        $this->paymentSucceeded('G2', $project->id, 4000);
        $this->assertSame('funded', $project->fresh()->status->value);
        $this->assertCount(1, $this->outbox('projects.project.funding_goal_reached.v1'));
        $this->assertSame('funded', $this->outbox('projects.project.status_changed.v1')[0]['to']);
    }

    public function test_contributions_are_refused_for_closed_draft_or_private_projects(): void
    {
        $completed = $this->project(['status' => 'completed']);
        $draft = $this->project(['status' => 'draft']);
        $private = $this->project(['is_public' => false]);
        $body = ['amount_minor' => 5000, 'msisdn' => '677000000', 'anonymous' => '1'];

        $this->post('/projects/'.$completed->slug.'/contribute', $body)->assertStatus(409);
        $this->post('/projects/'.$draft->slug.'/contribute', $body)->assertNotFound();
        $this->post('/projects/'.$private->slug.'/contribute', $body)->assertNotFound();
        $this->assertSame([], $this->initiated);
    }

    public function test_amount_limits_and_display_name_are_validated(): void
    {
        $project = $this->project();

        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 10, 'msisdn' => '677000000', 'anonymous' => '1'])
            ->assertSessionHasErrors('amount_minor');
        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 5000, 'msisdn' => '677000000'])
            ->assertSessionHasErrors('display_name');
        $this->post('/projects/'.$project->slug.'/contribute', ['amount_minor' => 5000, 'msisdn' => 'abc', 'anonymous' => '1'])
            ->assertSessionHasErrors('msisdn');
    }

    public function test_finance_admin_records_an_offline_grant(): void
    {
        $project = $this->project();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/projects/'.$project->slug.'/contributions', ['amount_minor' => 20000, 'source' => 'grant', 'display_name' => 'Partner Fund'])
            ->assertRedirect();

        $c = ProjectContribution::query()->sole();
        $this->assertSame('confirmed', $c->status);
        $this->assertSame('grant', $c->source);
        $this->assertSame(20000, (int) $project->fresh()->raised_minor);
        $this->assertCount(1, $this->outbox('projects.contribution.confirmed.v1'));
    }
}
