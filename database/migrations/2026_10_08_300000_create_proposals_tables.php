<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Governance proposals: the member "suggest" step before a motion is put to the vote. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('title', 160);
            $table->text('problem');
            $table->text('proposed_change');
            $table->text('rationale')->nullable();
            $table->string('category', 20);
            $table->string('sector', 80)->nullable();
            $table->json('attachments')->nullable();
            $table->string('status', 24)->default('draft');
            $table->unsignedInteger('supporters_count')->default(0);
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->foreignId('motion_id')->nullable()->constrained('motions')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('promoted_at')->nullable();
            $table->timestamps();

            $table->index('author_id');
            $table->index('reviewer_id');
            $table->index('motion_id');
            $table->index(['status', 'id']);
            $table->index(['category', 'id']);
        });

        Schema::create('proposal_supports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->timestamp('created_at')->nullable();

            $table->unique(['proposal_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('proposal_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('proposal_comments')->cascadeOnDelete();
            $table->text('body');
            $table->unsignedInteger('reports_count')->default(0);
            $table->timestamp('hidden_at')->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('hidden_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['proposal_id', 'id']);
            $table->index('user_id');
            $table->index('parent_id');
            $table->index('hidden_by');
        });

        Schema::create('proposal_comment_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('comment_id')->constrained('proposal_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['comment_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('proposal_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proposal_id')->constrained('proposals')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['proposal_id', 'id']);
            $table->index('actor_id');
        });

        if (Schema::hasTable('site_settings')) {
            Schema::table('site_settings', function (Blueprint $table): void {
                $table->unsignedInteger('proposal_support_threshold')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('site_settings', 'proposal_support_threshold')) {
            Schema::table('site_settings', function (Blueprint $table): void {
                $table->dropColumn('proposal_support_threshold');
            });
        }

        Schema::dropIfExists('proposal_events');
        Schema::dropIfExists('proposal_comment_reports');
        Schema::dropIfExists('proposal_comments');
        Schema::dropIfExists('proposal_supports');
        Schema::dropIfExists('proposals');
    }
};
