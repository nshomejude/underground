<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Projects transparency (ERP agent 9): the content row gains funding fields.
 * All additions are nullable or defaulted so the existing /projects cards keep working.
 * raised_minor is a cache maintained ONLY by the contribution-confirmed handler.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('status', 20)->default('draft')->index();
            $table->bigInteger('funding_goal_minor')->nullable();
            $table->bigInteger('raised_minor')->default(0);
            $table->char('currency', 3)->default('XAF');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('region')->nullable();
            $table->text('summary')->nullable();
            $table->boolean('is_public')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['is_public']);
            $table->dropColumn(['status', 'funding_goal_minor', 'raised_minor', 'currency', 'start_date', 'end_date', 'region', 'summary', 'is_public']);
        });
    }
};
