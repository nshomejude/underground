<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fee catalogue (fees agent A): flat-priced services (printing), the per-tier registration
 * fee, registration invoices, print requests and an audit history for every admin mutation.
 * The membership fee per tier is the dues schedule amount (dues_schedules), not stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_prices', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('label', 120);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->timestamps();
        });

        Schema::create('tier_fees', function (Blueprint $table): void {
            $table->id();
            $table->string('tier_slug', 64)->unique();
            $table->bigInteger('registration_fee_minor')->default(0);
            $table->char('currency', 3)->default('XAF');
            $table->timestamps();
        });

        Schema::create('registration_invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('application_reference', 64)->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email', 255)->index();
            $table->string('tier_slug', 64);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('status', 16)->default('issued');
            $table->timestamp('issued_at');
            $table->timestamp('paid_at')->nullable();
            $table->string('intent_id', 64)->nullable()->index();
            $table->foreignId('waived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('waived_reason', 500)->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index(['status', 'issued_at']);
            $table->index('waived_by');
        });

        Schema::create('print_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('document', 32);
            $table->string('document_ref', 64)->nullable();
            $table->string('fee_code', 64);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('status', 20)->default('pending_payment');
            $table->string('delivery_method', 16)->default('pickup');
            $table->string('delivery_address', 500)->nullable();
            $table->string('delivery_phone', 32)->nullable();
            $table->string('intent_id', 64)->nullable()->index();
            $table->string('card_path', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamps();

            $table->index('user_id');
            $table->index(['status', 'created_at']);
        });

        Schema::create('fee_history', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 40);
            $table->string('subject_id', 64);
            $table->string('action', 40);
            $table->string('from_value', 64)->nullable();
            $table->string('to_value', 64)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at');

            $table->index(['subject_type', 'subject_id']);
            $table->index('actor_id');
        });

        $now = now();
        DB::table('fee_prices')->insert([
            ['code' => 'certificate_print_security_paper', 'label' => 'Certificate printed on security paper', 'amount_minor' => 10_000, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'certificate_print_framed', 'label' => 'Certificate printed and framed', 'amount_minor' => 25_000, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'card_print', 'label' => 'Membership card printing', 'amount_minor' => 5_000, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Registration fees start at 0 ("not configured") until staff set them in /admin/fees.
        if (Schema::hasTable('membership_tiers')) {
            foreach (DB::table('membership_tiers')->pluck('slug') as $slug) {
                DB::table('tier_fees')->insert(['tier_slug' => $slug, 'registration_fee_minor' => 0, 'currency' => 'XAF', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_history');
        Schema::dropIfExists('print_requests');
        Schema::dropIfExists('registration_invoices');
        Schema::dropIfExists('tier_fees');
        Schema::dropIfExists('fee_prices');
    }
};
