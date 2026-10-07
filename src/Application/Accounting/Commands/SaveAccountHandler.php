<?php

declare(strict_types=1);

namespace Application\Accounting\Commands;

use Application\Accounting\Services\FinanceAudit;
use Application\Accounting\Services\FinanceGate;
use Domain\Accounting\Chart\AccountMap;
use Domain\Accounting\Chart\ChartCatalogue;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Support\Facades\DB;

final class SaveAccountHandler
{
    public function __construct(private readonly FinanceAudit $audit) {}

    public function __invoke(SaveAccount $command): int
    {
        FinanceGate::authorize($command->actorId);

        if (! preg_match('/^[1-9]\d{0,19}$/', $command->code)) {
            throw RuleViolation::invalid('An account code is digits starting with the class (1-9).', 'code');
        }
        if (trim($command->name) === '' || mb_strlen($command->name) > 255) {
            throw RuleViolation::invalid('A name (max 255 characters) is required.', 'name');
        }

        $chart = AccountMap::fromConfig()->chart;
        $existing = DB::table('ledger_accounts')->where('chart', $chart)->where('code', $command->code)->first();

        if ($existing !== null) {
            if (! $command->active && in_array($command->code, AccountMap::fromConfig()->all(), true)) {
                throw RuleViolation::conflict('This account is used by automatic posting rules and cannot be deactivated.', 'code');
            }
            DB::table('ledger_accounts')->where('id', $existing->id)->update(['name' => $command->name, 'is_active' => $command->active, 'updated_at' => now()]);
            $id = (int) $existing->id;
        } else {
            $codes = DB::table('ledger_accounts')->where('chart', $chart)->pluck('code')->map(fn ($c): string => (string) $c)->all();
            $parent = ChartCatalogue::parentOf($command->code, $codes);
            $id = (int) DB::table('ledger_accounts')->insertGetId([
                'chart' => $chart, 'code' => $command->code, 'name' => $command->name, 'class' => (int) $command->code[0],
                'type' => ChartCatalogue::typeOf($command->code),
                'parent_id' => $parent === null ? null : DB::table('ledger_accounts')->where('chart', $chart)->where('code', $parent)->value('id'),
                'is_active' => $command->active, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->audit->record('account.saved', 'ledger_account', $id, ['code' => $command->code, 'active' => $command->active]);

        return $id;
    }
}
