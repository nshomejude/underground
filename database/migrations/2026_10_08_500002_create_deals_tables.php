<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The deal pipeline between two members, and the history of every stage move. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('counterparty_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('connection_id')->nullable()->constrained('connections')->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained('opportunities')->nullOnDelete();
            $table->string('title', 160);
            $table->string('stage', 16)->default('lead');
            $table->bigInteger('value_minor')->nullable();
            $table->char('currency', 3)->default('XAF');
            $table->string('lost_reason', 300)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index('owner_id');
            $table->index('counterparty_id');
            $table->index('connection_id');
            $table->index('opportunity_id');
            $table->index(['stage', 'closed_at']);
        });

        Schema::create('deal_stage_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('deal_id')->constrained('deals')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_stage', 16)->nullable();
            $table->string('to_stage', 16);
            $table->bigInteger('value_minor')->nullable();
            $table->char('currency', 3)->nullable();
            $table->timestamp('changed_at');

            $table->index('deal_id');
            $table->index('changed_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deal_stage_changes');
        Schema::dropIfExists('deals');
    }
};
