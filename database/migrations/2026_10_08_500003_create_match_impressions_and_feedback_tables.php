<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which matches members were shown (top of the funnel) and what they thought of them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_impressions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('viewer_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject_type', 16)->default('member');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedSmallInteger('score');
            $table->string('score_band', 8);
            $table->string('surface', 24);
            $table->timestamp('shown_at');

            $table->index('viewer_id');
            $table->index(['subject_type', 'subject_id']);
            $table->index('shown_at');
        });

        Schema::create('match_feedback', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rater_id')->constrained('users')->cascadeOnDelete();
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->boolean('useful');
            $table->json('reasons')->nullable();
            $table->unsignedSmallInteger('score')->nullable();
            $table->string('score_band', 8);
            $table->timestamps();

            $table->unique(['rater_id', 'subject_type', 'subject_id']);
            $table->index('rater_id');
            $table->index(['score_band', 'useful']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_feedback');
        Schema::dropIfExists('match_impressions');
    }
};
