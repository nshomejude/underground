<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use Illuminate\Support\Facades\DB;

final class ProjectDeletionTest extends ProjectsTestCase
{
    public function test_a_project_with_contributions_cannot_be_deleted_and_the_admin_gets_a_message(): void
    {
        $project = $this->project();
        $this->paymentSucceeded('INTENT-DEL', $project->id, 5000);

        $this->actingAs($this->admin())->delete(route('admin.projects.destroy', $project->slug))
            ->assertRedirect(route('admin.projects.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('projects', ['id' => $project->id]);
        $this->actingAs($this->admin('Other'))->followingRedirects()->delete(route('admin.projects.destroy', $project->slug))
            ->assertOk()->assertSee('cannot be deleted');
    }

    public function test_a_project_with_expenses_cannot_be_deleted(): void
    {
        $project = $this->project();
        $admin = $this->admin();
        DB::table('project_expenses')->insert([
            'project_id' => $project->id, 'amount_minor' => 1000, 'category' => 'equipment',
            'description' => 'Seeds', 'spent_on' => now()->toDateString(), 'recorded_by' => $admin->id,
        ]);

        $this->actingAs($admin)->delete(route('admin.projects.destroy', $project->slug))->assertSessionHas('error');
        $this->assertDatabaseHas('projects', ['id' => $project->id]);
    }

    public function test_a_project_without_financial_records_is_deleted(): void
    {
        $project = $this->project();

        $this->actingAs($this->admin())->delete(route('admin.projects.destroy', $project->slug))
            ->assertRedirect(route('admin.projects.index'))->assertSessionHas('status');
        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }
}
