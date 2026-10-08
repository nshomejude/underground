<?php

declare(strict_types=1);

use Database\Seeders\MembershipTierSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Admin-editable public copy per tier (turnover band, audience line, features; FR + EN), with defaults. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_tiers', function (Blueprint $table): void {
            $table->json('public_content')->nullable();
        });

        foreach (MembershipTierSeeder::publicContent() as $slug => $content) {
            DB::table('membership_tiers')->where('slug', $slug)->whereNull('public_content')
                ->update(['public_content' => json_encode($content, JSON_UNESCAPED_UNICODE)]);
        }
    }

    public function down(): void
    {
        Schema::table('membership_tiers', function (Blueprint $table): void {
            $table->dropColumn('public_content');
        });
    }
};
