<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Analytics read models. The daily tables are rebuilt per date by `analytics:rollup`
 * (from base tables); analytics_daily_events is incremented by an outbox listener
 * (payments, dues, projects, companies, benefits...), so no other context's tables are read.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Membership snapshot per day and dimension (tier | sector | region): new that day, total at end of day.
        Schema::create('analytics_daily_members', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('dimension', 16);
            $table->string('bucket', 96);
            $table->unsignedInteger('new_count')->default(0);
            $table->unsignedInteger('total_count')->default(0);
            $table->unique(['date', 'dimension', 'bucket']);
        });

        // Activity counters per day: applications, votes, connections, API calls...
        Schema::create('analytics_daily_activity', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('metric', 64);
            $table->bigInteger('value')->default(0);
            $table->unique(['date', 'metric']);
        });

        // Governance participation per motion (rebuilt by each rollup).
        Schema::create('analytics_motion_turnout', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('motion_id')->unique();
            $table->string('title');
            $table->string('status', 32);
            $table->timestamp('opens_at')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->unsignedInteger('eligible_voters')->default(0);
            $table->unsignedInteger('votes_cast')->default(0);
            $table->unsignedSmallInteger('turnout_bp')->default(0);
            $table->timestamp('rolled_up_at');
        });

        // Outbox-fed totals: one row per (date, metric, bucket, currency).
        Schema::create('analytics_daily_events', function (Blueprint $table): void {
            $table->id();
            $table->date('date');
            $table->string('metric', 64);
            $table->string('bucket', 96)->default('');
            $table->char('currency', 3)->default('');
            $table->unsignedInteger('count')->default(0);
            $table->bigInteger('amount_minor')->default(0);
            $table->unique(['date', 'metric', 'bucket', 'currency']);
            $table->index(['metric', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_daily_events');
        Schema::dropIfExists('analytics_motion_turnout');
        Schema::dropIfExists('analytics_daily_activity');
        Schema::dropIfExists('analytics_daily_members');
    }
};
