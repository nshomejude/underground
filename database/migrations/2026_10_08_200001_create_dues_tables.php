<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dues: a schedule per tier and year, one invoice per member and year, a gapless
 * per-year number counter (locked row) and an audit history of status changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('tier_slug', 64);
            $table->unsignedSmallInteger('year');
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->date('due_date');
            $table->unsignedSmallInteger('grace_days')->default(30);
            $table->timestamps();

            $table->unique(['tier_slug', 'year']);
            $table->index('year');
        });

        Schema::create('dues_invoice_counters', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        Schema::create('dues_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->foreignId('schedule_id')->nullable()->constrained('dues_schedules')->nullOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('tier_slug', 64);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('status', 16)->default('issued');
            $table->date('due_date');
            $table->date('grace_until');
            $table->timestamp('issued_at');
            $table->timestamp('paid_at')->nullable();
            $table->string('intent_id', 64)->nullable()->index();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('waived_reason')->nullable();
            $table->timestamp('last_reminded_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'year']);
            $table->index(['status', 'grace_until']);
            $table->index(['year', 'status']);
        });

        Schema::create('dues_invoice_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('dues_invoices')->cascadeOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE INDEX dues_invoices_open_idx ON dues_invoices (user_id, grace_until) WHERE status = 'issued'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_invoice_history');
        Schema::dropIfExists('dues_invoices');
        Schema::dropIfExists('dues_invoice_counters');
        Schema::dropIfExists('dues_schedules');
    }
};
