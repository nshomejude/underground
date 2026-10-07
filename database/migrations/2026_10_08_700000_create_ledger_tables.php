<?php

use Domain\Accounting\Chart\ChartCatalogue;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Double-entry ledger. Money is bigint minor units + char(3) currency.
 * On PostgreSQL, triggers also enforce: lines are one-sided and non-negative,
 * every entry balances at commit (deferred constraint trigger), and posted
 * entries/lines are immutable (corrections by reversal only).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_charts', function (Blueprint $table): void {
            $table->string('code', 20)->primary();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('chart', 20);
            $table->string('code', 20);
            $table->string('name');
            $table->unsignedTinyInteger('class');
            $table->string('type', 20);
            $table->foreignId('parent_id')->nullable()->constrained('ledger_accounts')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->foreign('chart')->references('code')->on('ledger_charts');
            $table->unique(['chart', 'code']);
            $table->index('parent_id');
        });

        Schema::create('ledger_fiscal_years', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->string('status', 10)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('ledger_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fiscal_year_id')->constrained('ledger_fiscal_years');
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 10)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month']);
            $table->index('fiscal_year_id');
        });

        Schema::create('ledger_journals', function (Blueprint $table): void {
            $table->string('code', 10)->primary();
            $table->string('name');
            $table->timestamps();
        });

        // Gap-free counters (journal entries per journal+year, invoices/receipts per year), locked FOR UPDATE.
        Schema::create('ledger_sequences', function (Blueprint $table): void {
            $table->string('name', 40);
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_value')->default(0);
            $table->primary(['name', 'year']);
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('journal_code', 10);
            $table->unsignedSmallInteger('fiscal_year');
            $table->unsignedBigInteger('sequence');
            $table->date('entry_date');
            $table->foreignId('period_id')->constrained('ledger_periods');
            $table->string('chart', 20);
            $table->string('description', 500);
            $table->string('reference', 120)->nullable();
            $table->bigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('source_type', 80);
            $table->string('source_id', 120);
            $table->uuid('event_id')->nullable()->unique();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->foreignId('reversal_of')->nullable()->unique()->constrained('ledger_entries');
            $table->timestamp('posted_at');
            $table->foreign('journal_code')->references('code')->on('ledger_journals');
            $table->unique(['source_type', 'source_id']);
            $table->unique(['journal_code', 'fiscal_year', 'sequence']);
            $table->index('period_id');
            $table->index(['entry_date', 'id']);
            $table->index('reference');
        });

        Schema::create('ledger_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('entry_id')->constrained('ledger_entries');
            $table->foreignId('account_id')->constrained('ledger_accounts');
            $table->string('account_code', 20);
            $table->bigInteger('debit_minor')->default(0);
            $table->bigInteger('credit_minor')->default(0);
            $table->char('currency', 3);
            $table->date('entry_date');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('member_id')->nullable();
            $table->string('memo', 255)->nullable();
            $table->index('entry_id');
            $table->index(['account_id', 'entry_date']);
            $table->index(['project_id', 'entry_date']);
            $table->index('member_id');
        });

        // Numbered invoices / receipts (gap-free per kind and year).
        Schema::create('ledger_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('number', 40)->unique();
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('sequence');
            $table->foreignId('entry_id')->nullable()->constrained('ledger_entries');
            $table->unsignedBigInteger('member_id')->nullable();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('description', 500);
            $table->string('source_type', 80);
            $table->string('source_id', 120);
            $table->timestamp('issued_at');
            $table->timestamps();
            $table->unique(['kind', 'source_type', 'source_id']);
            $table->unique(['kind', 'year', 'sequence']);
            $table->index('entry_id');
            $table->index('member_id');
        });

        Schema::create('ledger_statement_lines', function (Blueprint $table): void {
            $table->id();
            $table->string('source', 20);
            $table->string('external_ref', 120);
            $table->date('txn_date');
            $table->bigInteger('amount_minor'); // signed: + money in, - money out
            $table->char('currency', 3);
            $table->string('description', 500)->nullable();
            $table->foreignId('matched_line_id')->nullable()->unique()->constrained('ledger_lines');
            $table->timestamp('matched_at')->nullable();
            $table->unsignedBigInteger('imported_by')->nullable();
            $table->timestamps();
            $table->unique(['source', 'external_ref']);
            $table->index(['source', 'matched_line_id']);
        });

        Schema::create('ledger_budgets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('account_code', 20)->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('label');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->timestamps();
            $table->unique(['fiscal_year', 'account_code', 'project_id']);
            $table->index('project_id');
        });

        Schema::create('ledger_audit', function (Blueprint $table): void {
            $table->id();
            $table->string('action', 60);
            $table->string('subject_type', 60);
            $table->string('subject_id', 120);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('created_at');
            $table->index(['subject_type', 'subject_id']);
            $table->index('actor_id');
        });

        $this->seed();

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ledger_lines ADD CONSTRAINT ledger_lines_one_sided CHECK (debit_minor >= 0 AND credit_minor >= 0 AND ((debit_minor = 0) <> (credit_minor = 0)))');
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION ledger_assert_balanced() RETURNS trigger AS $$
                DECLARE d bigint; c bigint;
                BEGIN
                    SELECT COALESCE(SUM(debit_minor),0), COALESCE(SUM(credit_minor),0) INTO d, c
                      FROM ledger_lines WHERE entry_id = NEW.entry_id;
                    IF d <> c THEN
                        RAISE EXCEPTION 'ledger entry % does not balance (debits %, credits %)', NEW.entry_id, d, c;
                    END IF;
                    RETURN NULL;
                END $$ LANGUAGE plpgsql;
                CREATE CONSTRAINT TRIGGER ledger_lines_balanced AFTER INSERT ON ledger_lines
                    DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION ledger_assert_balanced();

                CREATE OR REPLACE FUNCTION ledger_forbid_change() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'posted ledger rows are immutable: correct by reversal';
                END $$ LANGUAGE plpgsql;
                CREATE TRIGGER ledger_entries_immutable BEFORE UPDATE OR DELETE ON ledger_entries
                    FOR EACH ROW EXECUTE FUNCTION ledger_forbid_change();
                CREATE TRIGGER ledger_lines_immutable BEFORE UPDATE OR DELETE ON ledger_lines
                    FOR EACH ROW EXECUTE FUNCTION ledger_forbid_change();
            SQL);
        }
    }

    private function seed(): void
    {
        $now = now();

        foreach (ChartCatalogue::CHARTS as $chart => $name) {
            DB::table('ledger_charts')->insert(['code' => $chart, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);

            $accounts = ChartCatalogue::accounts($chart);
            $codes = array_map('strval', array_keys($accounts));
            $ids = [];

            foreach ($accounts as $code => $accountName) {
                $code = (string) $code;
                $parent = ChartCatalogue::parentOf($code, $codes);
                $ids[$code] = DB::table('ledger_accounts')->insertGetId([
                    'chart' => $chart, 'code' => $code, 'name' => $accountName, 'class' => (int) $code[0],
                    'type' => ChartCatalogue::typeOf($code), 'parent_id' => $parent === null ? null : $ids[$parent],
                    'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach ((array) config('accounting.journals') as $code => $name) {
            DB::table('ledger_journals')->insert(['code' => $code, 'name' => $name, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ledger_lines_immutable ON ledger_lines; DROP TRIGGER IF EXISTS ledger_entries_immutable ON ledger_entries; DROP TRIGGER IF EXISTS ledger_lines_balanced ON ledger_lines;');
        }

        foreach (['ledger_audit', 'ledger_budgets', 'ledger_statement_lines', 'ledger_documents', 'ledger_lines', 'ledger_entries',
            'ledger_sequences', 'ledger_journals', 'ledger_periods', 'ledger_fiscal_years', 'ledger_accounts', 'ledger_charts'] as $table) {
            Schema::dropIfExists($table);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS ledger_forbid_change(); DROP FUNCTION IF EXISTS ledger_assert_balanced();');
        }
    }
};
