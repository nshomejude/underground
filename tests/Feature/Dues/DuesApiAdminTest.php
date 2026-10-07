<?php

declare(strict_types=1);

namespace Tests\Feature\Dues;

use App\Models\MembershipPlan;
use App\Models\User;
use Application\Dues\Commands\IssueDuesInvoices;
use Illuminate\Support\Facades\DB;
use Infrastructure\Persistence\Eloquent\Dues\DuesInvoiceRecord;
use Infrastructure\Persistence\Eloquent\Dues\DuesScheduleRecord;
use Shared\Api\OpenApi\Registry;
use Shared\Bus\CommandBus;

final class DuesApiAdminTest extends DuesTestCase
{
    private function issue(): array
    {
        $this->schedule();
        $alice = $this->listed('Alice', 'micro-small-enterprise');
        $bob = $this->listed('Bob', 'micro-small-enterprise');
        $this->app->make(CommandBus::class)->dispatch(new IssueDuesInvoices(2026));

        return [$alice, $bob, DuesInvoiceRecord::query()->where('user_id', $alice->id)->firstOrFail()];
    }

    public function test_api_lists_shows_and_pays_own_invoices_only(): void
    {
        [$alice, $bob, $invoice] = $this->issue();
        $key = $this->keyFor($alice, ['dues:read', 'dues:write']);

        $this->getJson('/api/v1/dues', $key)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.number', $invoice->number)->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/v1/dues/'.$invoice->id, $key)->assertOk()->assertJsonPath('data.amount_minor', 50000);

        $other = DuesInvoiceRecord::query()->where('user_id', $bob->id)->value('id');
        $this->getJson('/api/v1/dues/'.$other, $key)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        $this->postJson('/api/v1/dues/'.$other.'/pay', ['msisdn' => '670000000'], $key)->assertNotFound();

        $this->postJson('/api/v1/dues/'.$invoice->id.'/pay', ['msisdn' => 'nope'], $key)->assertStatus(422);
        $res = $this->postJson('/api/v1/dues/'.$invoice->id.'/pay', ['msisdn' => '670000000'], $key + ['Idempotency-Key' => 'abc'])->assertStatus(202);
        $this->assertStringEndsWith('/payments/'.$res->json('data.intent_id'), $res->json('data.status_url'));
        $this->assertCount(1, $this->initiatedPayments);
    }

    public function test_api_scopes_are_enforced(): void
    {
        [$alice, , $invoice] = $this->issue();

        $this->getJson('/api/v1/dues', $this->keyFor($alice, ['profile:read']))->assertForbidden();
        $this->postJson('/api/v1/dues/'.$invoice->id.'/pay', ['msisdn' => '670000000'], $this->keyFor($alice, ['dues:read']))->assertForbidden();
        $this->getJson('/api/v1/subscriptions/me', $this->keyFor($alice, ['dues:read']))->assertForbidden();
        $this->getJson('/api/v1/subscriptions/me', $this->keyFor($alice, ['subscriptions:read']))->assertOk()->assertJsonPath('data.current', null);
    }

    public function test_api_plan_checkout(): void
    {
        $this->seedPlans();
        $plan = MembershipPlan::query()->where('tier_slug', 'standard-company')->firstOrFail();
        $plan->update(['currency' => 'XAF', 'price_minor' => 250000, 'billing_interval' => 'year']);
        $alice = $this->listed('Alice', 'micro-small-enterprise');
        $key = $this->keyFor($alice, ['plans:write']);

        $this->postJson('/api/v1/plans/'.$plan->id.'/checkout', ['msisdn' => '+237690000000'], $key)->assertStatus(202)->assertJsonStructure(['data' => ['intent_id', 'status_url']]);
        $this->postJson('/api/v1/plans/999999/checkout', ['msisdn' => '+237690000000'], $key)->assertNotFound();
    }

    public function test_openapi_registers_the_operations(): void
    {
        $ids = array_map(fn ($op) => $op->operationId, $this->app->make(Registry::class)->operations());

        foreach (['listDues', 'getDuesInvoice', 'payDuesInvoice', 'getMySubscriptions', 'checkoutPlan'] as $id) {
            $this->assertContains($id, $ids);
        }
    }

    public function test_admin_manages_schedules_issues_waives_and_exports(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_finance' => true]); // dues pages sit behind the finance gate
        $alice = $this->member('Alice', 'micro-small-enterprise');

        $this->actingAs($alice)->get(route('admin.dues.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.dues.schedules.store'), [
            'tier_slug' => 'micro-small-enterprise', 'year' => 2026, 'amount_minor' => 50000, 'due_date' => '2026-03-31', 'grace_days' => 30,
        ])->assertRedirect(route('admin.dues.schedules.index'));
        $schedule = DuesScheduleRecord::query()->firstOrFail();
        $this->actingAs($admin)->post(route('admin.dues.schedules.store'), [
            'tier_slug' => 'micro-small-enterprise', 'year' => 2026, 'amount_minor' => 1, 'due_date' => '2026-03-31', 'grace_days' => 0,
        ])->assertSessionHasErrors('year');
        $this->actingAs($admin)->put(route('admin.dues.schedules.update', $schedule->id), [
            'tier_slug' => 'micro-small-enterprise', 'year' => 2026, 'amount_minor' => 60000, 'due_date' => '2026-03-31', 'grace_days' => 15,
        ])->assertRedirect();
        $this->assertSame(60000, $schedule->fresh()->amount_minor);
        $this->actingAs($admin)->get(route('admin.dues.schedules.index'))->assertOk()->assertSee('micro-small-enterprise');

        $this->actingAs($admin)->post(route('admin.dues.issue'), ['year' => 2026])->assertSessionHas('status');
        $invoice = DuesInvoiceRecord::query()->firstOrFail();
        $this->actingAs($admin)->delete(route('admin.dues.schedules.destroy', $schedule->id))->assertSessionHasErrors('schedule');

        $this->actingAs($admin)->post(route('admin.dues.waive', $invoice->id), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.dues.waive', $invoice->id), ['reason' => 'Hardship relief'])->assertSessionHas('status');
        $this->assertSame('waived', $invoice->fresh()->status);
        $this->assertSame($admin->id, (int) DB::table('dues_invoice_history')->where('to_status', 'waived')->value('actor_id'));

        $this->actingAs($admin)->get(route('admin.dues.index', ['year' => 2026]))->assertOk()->assertSee($invoice->number);
        $csv = $this->actingAs($admin)->get(route('admin.dues.export', ['year' => 2026]))->assertOk()->streamedContent();
        $this->assertStringContainsString($invoice->number, $csv);
        $this->assertStringContainsString('waived', $csv);
    }
}
