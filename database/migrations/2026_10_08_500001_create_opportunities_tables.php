<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B2B opportunities (buy / sell / partner / tender postings) and the
 * expressions of interest members send in response.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('type', 16);
            $table->string('title', 160);
            $table->text('description');
            $table->json('sectors');
            $table->json('wanted_roles')->nullable();
            $table->string('region', 80)->nullable();
            $table->bigInteger('value_min_minor')->nullable();
            $table->bigInteger('value_max_minor')->nullable();
            $table->char('currency', 3)->default('XAF');
            $table->date('deadline')->nullable();
            $table->string('visibility', 16)->default('members');
            $table->string('status', 16)->default('open');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index('member_id');
            $table->index(['status', 'created_at']);
            $table->index('deadline');
        });

        Schema::create('opportunity_responses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('opportunity_id')->constrained('opportunities')->cascadeOnDelete();
            $table->foreignId('responder_id')->constrained('users')->cascadeOnDelete();
            $table->text('message');
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('match_score')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['opportunity_id', 'responder_id']);
            $table->index('opportunity_id');
            $table->index('responder_id');
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX opportunities_sectors_gin ON opportunities USING GIN ((sectors::jsonb))');
            DB::statement("CREATE INDEX opportunities_open_partial ON opportunities (created_at) WHERE status = 'open'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_responses');
        Schema::dropIfExists('opportunities');
    }
};
