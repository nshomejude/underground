<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The inherited per-tier USD fee bands that used to be written here were
     * retired: plans carry no price of their own, every tier pays the FCFA fee
     * catalogue (see FeeCatalogueSeeder and 2026_10_10_100001_apply_default_fee_catalogue).
     */
    public function up(): void
    {
        Schema::table('plan_change_requests', function (Blueprint $table): void {
            $table->unsignedBigInteger('amount_cents')->nullable()->after('note');
            $table->timestamp('applied_at')->nullable()->after('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::table('plan_change_requests', function (Blueprint $table): void {
            $table->dropColumn(['amount_cents', 'applied_at']);
        });
    }
};
