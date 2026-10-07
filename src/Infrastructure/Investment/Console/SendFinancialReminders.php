<?php

declare(strict_types=1);

namespace Infrastructure\Investment\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Infrastructure\Investment\Notifications\FinancialReportDue;

/**
 * Reminds the owner/admins of every active company that has not submitted last fiscal year's report.
 * Scheduled from InvestmentServiceProvider; safe to re-run (a company is reminded at most once a week).
 */
final class SendFinancialReminders extends Command
{
    protected $signature = 'financials:remind {--year= : Fiscal year (defaults to last calendar year)}';

    protected $description = 'Queue annual financial report reminders for companies that have not submitted';

    public function handle(): int
    {
        $year = (int) ($this->option('year') ?: now()->year - 1);

        $companies = DB::table('companies')->where('status', 'active')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('company_financial_reports')->select('company_id')->where('fiscal_year', $year)->whereIn('status', ['submitted', 'acknowledged']))
            ->whereNotIn('id', DB::table('investment_activity')->select('subject_id')->where('subject_type', 'company')
                ->where('action', 'financials.reminded')->where('note', (string) $year)->where('created_at', '>=', now()->subDays(7)))
            ->get(['id', 'legal_name', 'trade_name']);

        $sent = 0;

        foreach ($companies as $company) {
            $users = User::query()->whereIn('id', DB::table('company_members')->select('user_id')
                ->where('company_id', $company->id)->whereIn('role', ['owner', 'admin']))->get();

            foreach ($users as $user) {
                $user->notify(new FinancialReportDue((int) $company->id, (string) ($company->trade_name ?: $company->legal_name), $year));
                $sent++;
            }

            DB::table('investment_activity')->insert([
                'action' => 'financials.reminded', 'subject_type' => 'company', 'subject_id' => $company->id, 'note' => (string) $year, 'created_at' => now(),
            ]);
        }

        $this->info("Queued {$sent} reminder(s) for fiscal year {$year}.");

        return self::SUCCESS;
    }
}
