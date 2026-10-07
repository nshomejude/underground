<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_populates_every_module_and_is_idempotent(): void
    {
        $this->seed(DemoDataSeeder::class);

        $admin = User::query()->where('email', 'admin@underground.example')->firstOrFail();
        $this->assertTrue((bool) $admin->is_finance);

        foreach ([
            'companies' => 2, 'company_financial_reports' => 3, 'investment_opportunities' => 1, 'investment_interests' => 1,
            'dues_invoices' => 2, 'print_requests' => 1, 'proposals' => 1, 'petitions' => 1, 'petition_certificates' => 1,
            'benefit_vouchers' => 1, 'opportunities' => 1, 'deals' => 1, 'project_contributions' => 2, 'project_expenses' => 1,
            'project_kpis' => 1, 'ledger_entries' => 3, 'revenue_allocations' => 1, 'revenue_settlements' => 1,
        ] as $table => $min) {
            $this->assertGreaterThanOrEqual($min, DB::table($table)->count(), "{$table} is populated");
        }
        $this->assertSame('paid', DB::table('dues_invoices')->where('user_id', User::query()->where('email', DemoDataSeeder::OWNER_EMAIL)->value('id'))->value('status'));
        $this->assertSame(1, DB::table('benefit_vouchers')->where('status', 'redeemed')->count());

        $counts = fn () => [DB::table('users')->count(), DB::table('ledger_entries')->count(), DB::table('payment_intents')->count()];
        $before = $counts();
        $this->seed(DemoDataSeeder::class);
        $this->assertSame($before, $counts(), 'a second run changes nothing');
    }
}
