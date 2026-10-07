<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paid plan periods. A row starts `pending` when checkout begins and becomes
 * `active` (with its period) when the payment succeeds; `failed` / `expired` otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plan_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('membership_plans')->cascadeOnDelete();
            $table->foreignId('plan_change_request_id')->nullable()->constrained('plan_change_requests')->nullOnDelete();
            $table->string('status', 16)->default('pending');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('last_intent_id', 64)->nullable()->index();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'period_end']);
            $table->index('plan_id');
            $table->index('plan_change_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_subscriptions');
    }
};
