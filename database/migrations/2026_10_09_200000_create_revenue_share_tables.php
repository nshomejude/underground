<?php

use Domain\RevenueSharing\SplitCalculator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revenue sharing between FECAPME and the platform operator (Opesware):
 * beneficiaries, versioned split rules, per-payment allocations, settlements
 * (payouts to the operator), operator users and an audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenue_beneficiaries', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->boolean('is_residual')->default(false);
            $table->string('payable_account', 60)->nullable(); // logical ledger account
            $table->timestamps();
        });

        Schema::create('revenue_split_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('purpose', 60);
            $table->date('effective_from');
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['purpose', 'effective_from']);
            $table->index('created_by');
        });

        Schema::create('revenue_split_rule_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rule_id')->constrained('revenue_split_rules')->cascadeOnDelete();
            $table->foreignId('beneficiary_id')->constrained('revenue_beneficiaries');
            $table->unsignedInteger('percent_bp'); // 7200 = 72%
            $table->unique(['rule_id', 'beneficiary_id']);
            $table->index('beneficiary_id');
        });

        Schema::create('revenue_allocations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('source_event_id');
            $table->string('kind', 12); // allocation | reversal
            $table->string('intent_id', 64);
            $table->string('purpose', 60);
            $table->string('channel', 20); // mtn | orange | manual
            $table->string('provider', 40)->nullable();
            $table->foreignId('beneficiary_id')->constrained('revenue_beneficiaries');
            $table->foreignId('rule_id')->nullable()->constrained('revenue_split_rules');
            $table->unsignedInteger('percent_bp');
            $table->bigInteger('gross_minor');  // payment (or refund, negative) amount
            $table->bigInteger('amount_minor'); // this beneficiary's share, negative for a reversal
            $table->char('currency', 3);
            $table->date('occurred_on');
            $table->unsignedBigInteger('member_id')->nullable();
            $table->boolean('unmapped')->default(false);
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['source_event_id', 'beneficiary_id']);
            $table->index('intent_id');
            $table->index(['beneficiary_id', 'occurred_on']);
            $table->index('rule_id');
            $table->index('occurred_on');
            $table->index('member_id');
            $table->index('ledger_entry_id');
        });

        Schema::create('revenue_settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('beneficiary_id')->constrained('revenue_beneficiaries');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('settled_on');
            $table->string('reference', 120);
            $table->string('method', 20);
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->unsignedBigInteger('ledger_entry_id')->nullable();
            $table->timestamps();
            $table->index(['beneficiary_id', 'settled_on']);
            $table->index('recorded_by');
            $table->index('ledger_entry_id');
        });

        Schema::create('revenue_share_operators', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('beneficiary_id')->constrained('revenue_beneficiaries');
            $table->timestamps();
            $table->index('beneficiary_id');
        });

        Schema::create('revenue_share_audit', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 60);
            $table->string('subject_type', 40);
            $table->string('subject_id', 64);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->text('data')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id']);
            $table->index('actor_id');
        });

        $this->seed();
    }

    private function seed(): void
    {
        $now = now();
        $residual = (string) config('revenue_share.residual', 'fecapme');
        $ids = [];

        foreach ((array) config('revenue_share.beneficiaries') as $code => $b) {
            $ids[$code] = DB::table('revenue_beneficiaries')->insertGetId([
                'code' => $code, 'name' => $b['name'], 'is_residual' => $code === $residual,
                'payable_account' => $b['payable_account'] ?? null, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach ((array) config('revenue_share.initial_rules') as $purpose => $shares) {
            $rule = DB::table('revenue_split_rules')->insertGetId([
                'purpose' => $purpose, 'effective_from' => '2000-01-01', 'reason' => 'Règle initiale (contrat FECAPME / Opesware)',
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $bps = [];
            foreach ($shares as $code => $pct) {
                $bps[$code] = SplitCalculator::percentToBp((string) $pct);
            }
            $bps[$residual] = SplitCalculator::FULL - array_sum($bps);
            foreach ($bps as $code => $bp) {
                DB::table('revenue_split_rule_shares')->insert(['rule_id' => $rule, 'beneficiary_id' => $ids[$code], 'percent_bp' => $bp]);
            }
        }

        // Ledger accounts used by the split postings (Accounting context, erp-10), if the ledger exists.
        if (Schema::hasTable('ledger_accounts')) {
            foreach ((array) config('revenue_share.accounts') as $chart => $accounts) {
                if (! DB::table('ledger_charts')->where('code', $chart)->exists()) {
                    continue;
                }
                foreach ($accounts as [$code, $name]) {
                    $parent = null;
                    for ($len = strlen($code) - 1; $len >= 1 && $parent === null; $len--) {
                        $parent = DB::table('ledger_accounts')->where('chart', $chart)->where('code', substr($code, 0, $len))->value('id');
                    }
                    DB::table('ledger_accounts')->insertOrIgnore([
                        'chart' => $chart, 'code' => $code, 'name' => $name, 'class' => (int) $code[0],
                        'type' => $code[0] === '7' ? 'revenue' : 'liability', 'parent_id' => $parent,
                        'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ledger_accounts')) {
            foreach ((array) config('revenue_share.accounts') as $chart => $accounts) {
                foreach ($accounts as [$code]) {
                    $id = DB::table('ledger_accounts')->where('chart', $chart)->where('code', $code)->value('id');
                    if ($id !== null && ! DB::table('ledger_lines')->where('account_id', $id)->exists()) {
                        DB::table('ledger_accounts')->where('id', $id)->delete();
                    }
                }
            }
        }

        foreach (['revenue_share_audit', 'revenue_share_operators', 'revenue_settlements', 'revenue_allocations',
            'revenue_split_rule_shares', 'revenue_split_rules', 'revenue_beneficiaries'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
