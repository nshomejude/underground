<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * XAF price migration. `price_minor` is the checkout price in minor units of the plan's
 * currency. Existing `price_cents` values are copied verbatim (no FX conversion): the rows
 * keep their old currency (USD), and checkout only accepts XAF plans, so staff must set an
 * XAF price before a plan can be bought online. `price_cents` stays for the display bands.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_plans', function (Blueprint $table): void {
            $table->bigInteger('price_minor')->nullable();
        });

        Schema::table('membership_plans', function (Blueprint $table): void {
            $table->string('currency', 3)->default('XAF')->change();
        });

        DB::table('membership_plans')->whereNotNull('price_cents')->update(['price_minor' => DB::raw('price_cents')]);
    }

    public function down(): void
    {
        Schema::table('membership_plans', function (Blueprint $table): void {
            $table->string('currency', 3)->default('USD')->change();
        });

        Schema::table('membership_plans', function (Blueprint $table): void {
            $table->dropColumn('price_minor');
        });
    }
};
