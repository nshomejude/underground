<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Benefits context: partners offering member benefits, the benefit catalogue,
 * vouchers members claim and partners redeem, and the admin audit history.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('benefit_partners', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->string('contact_email')->nullable();
            $table->text('description')->nullable();
            // The partner's operator account: may redeem this partner's vouchers (web or API key with benefits:redeem).
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index('user_id');
        });

        Schema::create('benefits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('partner_id')->constrained('benefit_partners')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category', 64)->index();
            $table->string('summary', 300);
            $table->text('description')->nullable();
            $table->text('terms')->nullable();
            $table->string('kind', 32)->default('discount_percent');
            $table->bigInteger('value')->nullable();
            $table->char('currency', 3)->default('XAF');
            $table->unsignedTinyInteger('min_tier_rank')->default(1);
            $table->boolean('requires_good_standing')->default(true);
            $table->unsignedInteger('per_member_limit')->nullable();
            $table->unsignedInteger('total_limit')->nullable();
            $table->unsignedInteger('claimed_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->timestamps();
            $table->index('partner_id');
        });

        Schema::create('benefit_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('benefit_id')->constrained('benefits')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('verify_token', 64)->unique();
            $table->string('status', 16)->default('issued')->index();
            $table->timestamp('issued_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->foreignId('redeemed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('redemption_note', 300)->nullable();
            $table->timestamps();
            $table->index('benefit_id');
            $table->index(['user_id', 'benefit_id']);
            $table->index('redeemed_by');
            $table->index('redeemed_at');
        });

        Schema::create('benefit_history', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 32);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
            $table->index('actor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('benefit_history');
        Schema::dropIfExists('benefit_vouchers');
        Schema::dropIfExists('benefits');
        Schema::dropIfExists('benefit_partners');
    }
};
