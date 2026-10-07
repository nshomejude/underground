<?php

declare(strict_types=1);

namespace Tests\Feature\Projects;

use Illuminate\Support\Facades\Route;
use Infrastructure\Projects\Models\ProjectContribution;
use Shared\Api\OpenApi\Registry;

final class ProjectsApiTest extends ProjectsTestCase
{
    public function test_every_projects_api_route_needs_a_key_a_scope_and_the_tier_limiter(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/projects'));
        $this->assertCount(14, $routes);

        foreach ($routes as $route) {
            $mw = $route->gatherMiddleware();
            $this->assertContains('throttle:api-tier', $mw, $route->uri());
            if (in_array('api.staff:projects:write', $mw, true)) {
                continue; // staff writes: a staff key (admin + 2FA), not a member key
            }
            $this->assertContains('api.key', $mw, $route->uri());
            $this->assertContains('api.meter', $mw, $route->uri());
            $this->assertNotEmpty(preg_grep('/^api\.scope:projects:/', $mw), $route->uri());
        }

        $this->getJson('/api/v1/projects')->assertStatus(401);
    }

    public function test_list_and_show_carry_funding_stats_and_hide_private_projects(): void
    {
        $me = $this->listed('Reader');
        $public = $this->project(['funding_goal_minor' => 10_000]);
        $private = $this->project(['is_public' => false]);
        $draft = $this->project(['status' => 'draft']);
        $this->paymentSucceeded('I1', $public->id, 2_500);
        $key = $this->keyFor($me, ['projects:read']);

        $list = $this->getJson('/api/v1/projects', $key)->assertOk()->assertJsonCount(1, 'data');
        $list->assertJsonPath('data.0.id', $public->id)->assertJsonPath('data.0.funding.raised_minor', 2_500)
            ->assertJsonPath('data.0.funding.percent_funded', 25)->assertJsonPath('data.0.funding.remaining_minor', 7_500)
            ->assertJsonPath('data.0.funding.currency', 'XAF');

        $this->getJson('/api/v1/projects/'.$public->slug, $key)->assertOk()
            ->assertJsonPath('data.funding.raised_minor', 2_500)->assertJsonStructure(['data' => ['kpis', 'beneficiaries', 'milestones', 'spending_by_category']]);
        $this->getJson('/api/v1/projects/'.$public->id, $key)->assertOk();

        foreach ([$private, $draft] as $hidden) {
            $this->getJson('/api/v1/projects/'.$hidden->id, $key)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
            $this->getJson('/api/v1/projects/'.$hidden->id.'/contributions', $key)->assertNotFound();
            $this->get('/projects/'.$hidden->slug)->assertNotFound();
        }
    }

    public function test_reads_need_the_projects_read_scope(): void
    {
        $me = $this->listed('Reader');
        $this->getJson('/api/v1/projects', $this->keyFor($me, ['directory:read']))
            ->assertStatus(403)->assertJsonPath('required_scope', 'projects:read');
    }

    public function test_public_contribution_list_honours_anonymity(): void
    {
        $me = $this->listed('Reader');
        $donor = $this->listed('Very Private Person');
        $project = $this->project();
        ProjectContribution::query()->create(['project_id' => $project->id, 'intent_id' => 'N1', 'member_id' => $donor->id, 'is_anonymous' => true, 'amount_minor' => 1000, 'status' => 'pending']);
        ProjectContribution::query()->create(['project_id' => $project->id, 'intent_id' => 'N2', 'display_name' => 'Ets Ngono', 'is_anonymous' => false, 'amount_minor' => 2000, 'status' => 'pending']);
        $this->paymentSucceeded('N1', $project->id, 1000, $donor->id);
        $this->paymentSucceeded('N2', $project->id, 2000);

        $res = $this->getJson('/api/v1/projects/'.$project->id.'/contributions', $this->keyFor($me, ['projects:read']))->assertOk();
        $this->assertEqualsCanonicalizing(['Anonymous', 'Ets Ngono'], collect($res->json('data'))->pluck('contributor')->all());
        $this->assertStringNotContainsString('Very Private Person', $res->getContent());
        $this->assertStringNotContainsString($donor->email, $res->getContent());
        $this->assertArrayNotHasKey('member_id', $res->json('data.0'));

        $this->get('/projects/'.$project->slug)->assertSee('Ets Ngono')->assertDontSee('Very Private Person');
    }

    public function test_idempotency_keys_are_scoped_per_user_so_they_cannot_be_squatted(): void
    {
        $a = $this->listed('Donor A');
        $b = $this->listed('Donor B');
        $project = $this->project();
        $body = ['amount_minor' => 5000, 'msisdn' => '+237690000000', 'anonymous' => true];

        $first = $this->postJson('/api/v1/projects/'.$project->id.'/contributions', $body, $this->keyFor($a, ['projects:contribute']) + ['Idempotency-Key' => 'shared'])
            ->assertStatus(202)->json('data.intent_id');
        $second = $this->postJson('/api/v1/projects/'.$project->id.'/contributions', $body, $this->keyFor($b, ['projects:contribute']) + ['Idempotency-Key' => 'shared'])
            ->assertStatus(202)->json('data.intent_id');

        $this->assertNotSame($first, $second);
        $this->assertStringContainsString('proj:'.$a->id.':shared', $this->initiated[0]->idempotencyKey);
        $this->assertStringContainsString('proj:'.$b->id.':shared', $this->initiated[1]->idempotencyKey);
    }

    public function test_member_contributes_through_the_api(): void
    {
        $me = $this->listed('Donor');
        $project = $this->project();
        $key = $this->keyFor($me, ['projects:contribute']) + ['Idempotency-Key' => 'k-1'];

        $res = $this->postJson('/api/v1/projects/'.$project->id.'/contributions', ['amount_minor' => 5000, 'msisdn' => '+237690000000', 'anonymous' => false, 'display_name' => 'Donor SARL'], $key)
            ->assertStatus(202)->assertJsonPath('data.status', 'pending');
        $intent = $res->json('data.intent_id');
        $this->assertStringEndsWith('/payments/'.$intent, $res->json('data.payment_url'));
        $this->assertSame($me->id, $this->initiated[0]->payerUserId);
        $this->assertSame($me->id, (int) ProjectContribution::query()->sole()->member_id);

        $this->postJson('/api/v1/projects/999999/contributions', ['amount_minor' => 5000, 'msisdn' => '690000000'], $this->keyFor($me, ['projects:contribute']))
            ->assertNotFound();
        $this->postJson('/api/v1/projects/'.$project->id.'/contributions', ['amount_minor' => 5000], $this->keyFor($me, ['projects:contribute']))
            ->assertStatus(422);
    }

    public function test_admin_writes_need_admin_rights_and_emit_events(): void
    {
        $member = $this->listed('Member');
        $admin = $this->admin();
        $project = $this->project();

        $this->postJson('/api/v1/projects/'.$project->id.'/status', ['status' => 'in_progress'], $this->keyFor($member, ['projects:write']))
            ->assertStatus(403);

        $key = $this->keyFor($admin, ['projects:write']);
        $this->postJson('/api/v1/projects/'.$project->id.'/status', ['status' => 'in_progress'], $key)->assertOk();
        $this->postJson('/api/v1/projects/'.$project->id.'/status', ['status' => 'draft'], $key)->assertStatus(409);
        $this->patchJson('/api/v1/projects/'.$project->id.'/funding', ['funding_goal_minor' => 3000, 'is_public' => true], $key)->assertOk();
        $kpi = $this->postJson('/api/v1/projects/'.$project->id.'/kpis', ['name' => 'Jobs', 'target' => 50], $key)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/projects/'.$project->id.'/kpis/'.$kpi.'/readings', ['value' => 10, 'as_of' => '2026-10-01'], $key)->assertCreated();
        $this->putJson('/api/v1/projects/'.$project->id.'/beneficiaries', ['category' => 'jobs', 'planned' => 50, 'actual' => 10], $key)->assertOk();
        $this->postJson('/api/v1/projects/'.$project->id.'/updates', ['title' => 'Kick-off', 'body' => 'Started.'], $key)->assertCreated();
        $this->postJson('/api/v1/projects/'.$project->id.'/expenses', ['amount_minor' => 1000, 'category' => 'travel', 'description' => 'Bus', 'spent_on' => '2026-10-01'], $key)->assertCreated();

        $read = $this->keyFor($member, ['projects:read']);
        $this->getJson('/api/v1/projects/'.$project->id.'/updates', $read)->assertOk()->assertJsonPath('data.0.title', 'Kick-off');
        $this->getJson('/api/v1/projects/'.$project->id.'/expenses', $read)->assertOk()->assertJsonPath('data.0.category', 'travel');
        $this->getJson('/api/v1/projects/'.$project->id.'/beneficiaries', $read)->assertOk()->assertJsonPath('data.categories.0.actual', 10);
        $this->getJson('/api/v1/projects/'.$project->id, $read)->assertJsonPath('data.kpis.0.progress_percent', 20);
    }

    public function test_openapi_documents_every_projects_operation(): void
    {
        $paths = collect($this->app->make(Registry::class)->operations())->map(fn ($op) => $op->method.' '.$op->path);

        foreach (['GET /projects', 'GET /projects/{project}', 'GET /projects/{project}/expenses', 'POST /projects/{id}/contributions', 'PATCH /projects/{id}/funding'] as $op) {
            $this->assertContains($op, $paths->all());
        }
        $this->assertArrayHasKey('projects:read', config('api.scopes'));
    }
}
