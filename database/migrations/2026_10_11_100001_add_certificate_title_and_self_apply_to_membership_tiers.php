<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Each membership tier issues its own certificate type (certificate_title) and
 * may be closed to public applications (self_apply = false: admin-assigned only,
 * e.g. Honorary/Special).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_tiers', function (Blueprint $table): void {
            $table->string('certificate_title')->nullable()->after('audience');
            $table->boolean('self_apply')->default(true)->after('certificate_title');
        });
    }

    public function down(): void
    {
        Schema::table('membership_tiers', function (Blueprint $table): void {
            $table->dropColumn(['certificate_title', 'self_apply']);
        });
    }
};
