<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use App\Models\User;
use Application\Projects\Commands\RecordProjectExpense;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\Models\ProjectHistory;
use Infrastructure\Projects\Models\ProjectKpi;
use Infrastructure\Projects\Models\ProjectMilestone;
use Infrastructure\Projects\Models\ProjectUpdate;
use Shared\Bus\CommandBus;

final class ProjectAdminTest extends ProjectsTestCase
{
    public function test_admin_page_renders_and_non_admins_are_kept_out(): void
    {
        $project = $this->project();

        $this->actingAs($this->admin())->get('/admin/projects/'.$project->slug.'/transparency')
            ->assertOk()->assertSee('Funding &amp; visibility', false);
        $this->actingAs(User::factory()->create())->get('/admin/projects/'.$project->slug.'/transparency')->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/admin/projects/'.$project->slug.'/status', ['status' => 'cancelled'])->assertForbidden();
    }

    public function test_existing_content_crud_index_links_to_funding(): void
    {
        $project = $this->project();

        $this->actingAs($this->admin())->get('/admin/projects')->assertOk()
            ->assertSee(route('admin.projects.transparency.show', $project->slug), false);
    }

    public function test_admin_sets_funding_and_moves_status_with_audit(): void
    {
        $project = $this->project(['status' => 'draft', 'funding_goal_minor' => null, 'is_public' => false]);
        $admin = $this->admin();
        $base = '/admin/projects/'.$project->slug;

        $this->actingAs($admin)->post($base.'/status', ['status' => 'fundraising'])->assertSessionHasErrors('funding_goal_minor');

        $this->actingAs($admin)->post($base.'/funding', [
            'funding_goal_minor' => 2_000_000, 'currency' => 'XAF', 'start_date' => '2026-11-01', 'end_date' => '2027-06-30',
            'region' => 'Littoral', 'summary' => 'Cold chain for SMEs', 'is_public' => '1',
        ])->assertRedirect();
        $this->actingAs($admin)->post($base.'/status', ['status' => 'fundraising'])->assertRedirect();
        $this->actingAs($admin)->post($base.'/status', ['status' => 'completed'])->assertSessionHasErrors('status');

        $fresh = $project->fresh();
        $this->assertSame(2_000_000, $fresh->funding_goal_minor);
        $this->assertSame('fundraising', $fresh->status->value);
        $this->assertTrue($fresh->is_public);
        $this->assertSame(['funding.updated', 'status.changed'], ProjectHistory::query()->orderBy('id')->pluck('action')->all());
        $this->assertSame(['project_id' => $project->id, 'from' => 'draft', 'to' => 'fundraising', 'actor_id' => $admin->id],
            $this->outbox('projects.project.status_changed.v1')[0]);
    }

    public function test_kpi_history_is_preserved_and_current_follows_the_latest_reading(): void
    {
        $project = $this->project();
        $admin = $this->admin();
        $base = '/admin/projects/'.$project->slug;

        $this->actingAs($admin)->post($base.'/kpis', ['name' => 'SMEs trained', 'unit' => 'SMEs', 'baseline' => 0, 'target' => 200])->assertRedirect();
        $kpi = ProjectKpi::query()->sole();
        $this->actingAs($admin)->post($base.'/kpis/'.$kpi->id.'/readings', ['value' => 40, 'as_of' => '2026-08-01']);
        $this->actingAs($admin)->post($base.'/kpis/'.$kpi->id.'/readings', ['value' => 120, 'as_of' => '2026-10-01']);
        $this->actingAs($admin)->post($base.'/kpis/'.$kpi->id.'/readings', ['value' => 90, 'as_of' => '2026-09-01']); // late entry

        $kpi->refresh();
        $this->assertSame(120.0, (float) $kpi->current);
        $this->assertSame([40.0, 90.0, 120.0], $kpi->readings->pluck('value')->map(fn ($v) => (float) $v)->all());
        $this->assertCount(3, $this->outbox('projects.kpi.reading_recorded.v1'));

        $this->getJson('/projects/'.$project->slug)->assertOk();
        $this->get('/projects/'.$project->slug)->assertSee('SMEs trained')->assertSee('60%');
    }

    public function test_beneficiaries_planned_vs_actual_and_named_companies_need_consent(): void
    {
        $project = $this->project();
        $admin = $this->admin();
        $base = '/admin/projects/'.$project->slug;

        $this->actingAs($admin)->post($base.'/beneficiaries', ['category' => 'smes', 'planned' => 100, 'actual' => 35])->assertRedirect();
        $this->actingAs($admin)->post($base.'/beneficiaries', ['category' => 'smes', 'planned' => 100, 'actual' => 40]); // upsert
        $this->actingAs($admin)->post($base.'/beneficiaries', ['category' => 'region', 'label' => 'Adamaoua', 'planned' => 10, 'actual' => 4]);
        $this->actingAs($admin)->post($base.'/beneficiaries', ['category' => 'region', 'planned' => 1, 'actual' => 1])->assertSessionHasErrors('label');
        $this->actingAs($admin)->post($base.'/named-beneficiaries', ['name' => 'Agro Plus SARL', 'consent_public' => '1']);
        $this->actingAs($admin)->post($base.'/named-beneficiaries', ['name' => 'Secret Co']);

        $page = $this->get('/projects/'.$project->slug)->assertOk();
        $page->assertSee('SMEs supported')->assertSee('Adamaoua')->assertSee('Agro Plus SARL')->assertDontSee('Secret Co');
    }

    public function test_expenses_need_finance_rights_and_big_ones_a_second_approver(): void
    {
        Storage::fake('local');
        config(['projects.expense_second_approval_minor' => 100_000]);
        $project = $this->project();
        $maker = $this->admin('Maker');
        $checker = $this->admin('Checker');
        $base = '/admin/projects/'.$project->slug;

        $this->actingAs($maker)->post($base.'/expenses', [
            'amount_minor' => 50_000, 'category' => 'training', 'description' => 'Workshop venue', 'spent_on' => '2026-10-01',
            'receipt' => UploadedFile::fake()->create('r.pdf', 20, 'application/pdf'),
        ])->assertRedirect();
        $this->actingAs($maker)->post($base.'/expenses', [
            'amount_minor' => 500_000, 'category' => 'equipment', 'description' => 'Cold room', 'spent_on' => '2026-10-02',
        ])->assertRedirect();

        [$small, $big] = ProjectExpense::query()->orderBy('id')->get()->all();
        $this->assertSame('recorded', $small->status);
        Storage::disk('local')->assertExists($small->receipt_path);
        $this->assertSame('pending_approval', $big->status);
        $this->assertCount(1, $this->outbox('projects.expense.recorded.v1'));

        $this->actingAs($maker)->post($base.'/expenses/'.$big->id.'/approve')->assertForbidden();
        $this->actingAs($checker)->post($base.'/expenses/'.$big->id.'/approve')->assertRedirect();
        $this->assertSame('recorded', $big->fresh()->status);
        $this->assertSame($checker->id, (int) $big->fresh()->approved_by);

        $events = $this->outbox('projects.expense.recorded.v1');
        $this->assertCount(2, $events);
        $this->assertSame(['expense_id', 'project_id', 'amount_minor', 'currency', 'category', 'recorded_by', 'recorded_at'], array_keys($events[1]));
        $this->assertSame($maker->id, $events[1]['recorded_by']);

        $this->assertSame(550_000, $project->fresh()->funding()->spentMinor);
        $this->get('/projects/'.$project->slug)->assertSee('Equipment')->assertSee('Training');
        $this->get(route('projects.expenses.receipt', $small->id))->assertOk();
        $this->get(route('projects.expenses.receipt', $big->id))->assertNotFound();
    }

    public function test_splitting_an_expense_for_one_payee_does_not_bypass_the_second_approval(): void
    {
        config(['projects.expense_second_approval_minor' => 100_000, 'projects.expense_split_window_days' => 30]);
        $project = $this->project();
        $maker = $this->admin('Maker');
        $record = fn (int $amount, ?string $supplier) => $this->app->make(CommandBus::class)->dispatch(
            new RecordProjectExpense($maker->id, $project->id, $amount, 'equipment', $supplier, 'Part', '2026-10-01', null),
        );

        $a = $record(60_000, 'Froid Plus SARL');
        $b = $record(60_000, ' froid plus sarl '); // same payee, cumulated 120 000 > 100 000
        $c = $record(60_000, 'Other Supplier');    // a different payee stays under the threshold

        $this->assertSame('recorded', ProjectExpense::query()->find($a)->status);
        $this->assertSame('pending_approval', ProjectExpense::query()->find($b)->status);
        $this->assertSame('recorded', ProjectExpense::query()->find($c)->status);

        // Outside the rolling window the earlier spend no longer counts.
        $this->travel(31)->days();
        $this->assertSame('recorded', ProjectExpense::query()->find($record(60_000, 'Froid Plus SARL'))->status);
    }

    public function test_updates_with_attachments_are_published(): void
    {
        Storage::fake('public');
        $project = $this->project();

        $this->actingAs($this->admin())->post('/admin/projects/'.$project->slug.'/updates', [
            'title' => 'Q3 report', 'body' => 'We trained 40 SMEs.',
            'attachments' => [UploadedFile::fake()->create('q3.pdf', 50, 'application/pdf')],
        ])->assertRedirect();

        $update = ProjectUpdate::query()->with('attachments')->sole();
        $this->assertCount(1, $update->attachments);
        Storage::disk('public')->assertExists($update->attachments[0]->path);
        $this->get('/projects/'.$project->slug)->assertSee('Q3 report')->assertSee('q3.pdf');
        $this->assertCount(1, $this->outbox('projects.update.published.v1'));
    }

    public function test_milestones_timeline(): void
    {
        $project = $this->project();
        $admin = $this->admin();
        $base = '/admin/projects/'.$project->slug;

        $this->actingAs($admin)->post($base.'/milestones', ['title' => 'Site selected', 'due_date' => '2026-12-01'])->assertRedirect();
        $id = ProjectMilestone::query()->value('id');
        $this->actingAs($admin)->post($base.'/milestones/'.$id.'/complete')->assertRedirect();

        $this->assertNotNull(ProjectMilestone::query()->value('completed_at'));
        $this->get('/projects/'.$project->slug)->assertSee('Site selected');
    }
}
