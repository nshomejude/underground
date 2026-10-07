<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Payments core: intents, provider attempts, inbound webhook receipts, status history, reconciliation queue. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_intents', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->string('purpose', 40);
            $table->string('payable_type', 60);
            $table->string('payable_id', 64);
            $table->foreignId('payer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('channel', 30);
            $table->string('provider', 30);
            $table->string('provider_reference', 255)->nullable(); // Orange: order_id|amount|pay_token, stored verbatim
            $table->string('provider_transaction_id', 191)->nullable();
            $table->string('msisdn_masked', 40);
            $table->string('msisdn_hash', 64);
            $table->string('status', 20)->default('pending');
            $table->string('idempotency_key', 255)->unique();
            $table->string('description', 255)->default('');
            $table->text('notification_secret')->nullable();
            $table->text('redirect_url')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('succeeded_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->bigInteger('refunded_amount_minor')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('manual_reason', 500)->nullable();
            $table->string('attachment_path', 255)->nullable();
            $table->timestamps();

            $table->index('payer_user_id');
            $table->index('recorded_by');
            $table->index(['payable_type', 'payable_id']);
            $table->index(['status', 'expires_at']);
            $table->index(['provider', 'provider_reference']);
            $table->index('msisdn_hash');
            $table->index('created_at');
        });

        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('intent_id', 26);
            $table->foreign('intent_id')->references('id')->on('payment_intents')->cascadeOnDelete();
            $table->string('operation', 20);
            $table->boolean('success');
            $table->json('response')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('intent_id');
        });

        Schema::create('payment_webhook_receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 30);
            $table->string('event_id', 191);
            $table->string('intent_id', 26)->nullable();
            $table->foreign('intent_id')->references('id')->on('payment_intents')->nullOnDelete();
            $table->boolean('signature_valid');
            $table->text('payload');
            $table->string('ip', 45)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['provider', 'event_id']);
            $table->index('intent_id');
        });

        Schema::create('payment_status_history', function (Blueprint $table): void {
            $table->id();
            $table->string('intent_id', 26);
            $table->foreign('intent_id')->references('id')->on('payment_intents')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->string('actor_id', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('intent_id');
        });

        Schema::create('reconciliation_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->string('intent_id', 26)->nullable();
            $table->foreign('intent_id')->references('id')->on('payment_intents')->nullOnDelete();
            $table->string('provider', 30);
            $table->string('kind', 40);
            $table->json('details')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('resolution_note', 1000)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index('intent_id');
            $table->index('resolved_by');
            $table->index(['status', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("create index payment_intents_open_idx on payment_intents (updated_at) where status in ('pending', 'processing')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_exceptions');
        Schema::dropIfExists('payment_status_history');
        Schema::dropIfExists('payment_webhook_receipts');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('payment_intents');
    }
};
