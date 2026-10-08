<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M1 (double payment of an invoice):
 *  - at most one open (pending/processing) intent per single-settlement payable (invoice, print
 *    request, plan checkout), enforced by a partial unique index where the engine supports it
 *    (PostgreSQL, SQLite); InitiatePayment returns the open intent instead of starting another;
 *  - payment_intents.duplicate_of marks a success for a payable that another intent already
 *    settled: it is booked to suspense and flagged for refund, never treated as revenue.
 */
return new class extends Migration
{
    private const INDEX = 'payment_intents_one_active_per_payable';

    /** Keep in sync with config('payments.single_settlement_payables'). */
    private const PAYABLES = ['dues_invoice', 'registration_invoice', 'plan_subscription', 'print_request'];

    public function up(): void
    {
        Schema::table('payment_intents', function (Blueprint $table): void {
            $table->string('duplicate_of', 26)->nullable()->after('refunded_amount_minor');
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            $types = implode(', ', array_map(static fn (string $t): string => "'{$t}'", self::PAYABLES));
            DB::statement('CREATE UNIQUE INDEX '.self::INDEX.' ON payment_intents (payable_type, payable_id) '
                ."WHERE status IN ('pending', 'processing') AND payable_type IN ({$types})");
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS '.self::INDEX);
        }

        Schema::table('payment_intents', function (Blueprint $table): void {
            $table->dropColumn('duplicate_of');
        });
    }
};
