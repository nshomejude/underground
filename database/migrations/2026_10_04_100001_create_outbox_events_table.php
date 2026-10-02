<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table): void {
            $table->id('seq'); // insertion order, drives per-aggregate ordering
            $table->uuid('id')->unique(); // the domain event uuid
            $table->string('type');
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->string('actor_id')->nullable();
            $table->json('payload');
            $table->timestamp('occurred_at', 6);
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('available_at')->nullable(); // retry backoff
            $table->text('last_error')->nullable();

            $table->index(['published_at', 'failed_at', 'seq']);
            $table->index(['aggregate_type', 'aggregate_id']);
        });

        Schema::create('processed_events', function (Blueprint $table): void {
            $table->id();
            $table->uuid('event_id');
            $table->string('listener');
            $table->timestamp('processed_at');

            $table->unique(['event_id', 'listener']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('processed_events');
        Schema::dropIfExists('outbox_events');
    }
};
