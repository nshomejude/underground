<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Investment context (ERP agent 11): investor profiles, funding rounds, interests, data-room log, follows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('organisation')->nullable();
            $table->string('kind', 32)->default('individual'); // individual|fund|bank|dfi|corporate|other
            $table->text('bio')->nullable();
            $table->string('status', 16)->default('pending')->index(); // pending|approved|rejected
            $table->foreignId('reviewed_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
        });

        Schema::create('investment_opportunities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('summary')->nullable();
            $table->bigInteger('amount_sought_minor');
            $table->bigInteger('min_ticket_minor')->nullable();
            $table->char('currency', 3)->default('XAF');
            $table->string('instrument', 16)->index(); // equity|debt|grant|revenue_share|other
            $table->string('stage', 16)->nullable()->index(); // idea|seed|early|growth|mature
            $table->json('use_of_funds')->nullable(); // [{label, amount_minor}]
            $table->json('traction')->nullable(); // milestones, customers, revenue_band, employees, certifications, awards, past_funding
            $table->text('assets')->nullable();
            $table->json('team')->nullable(); // [{name, role}]
            $table->boolean('share_financials')->default(false);
            $table->date('deadline')->nullable();
            $table->string('status', 16)->default('draft')->index(); // draft|published|closed
            $table->string('close_reason', 16)->nullable(); // funded|withdrawn
            $table->boolean('is_hidden')->default(false); // admin moderation
            $table->text('moderation_note')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('investment_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('opportunity_id')->index()->constrained('investment_opportunities')->cascadeOnDelete();
            $table->string('kind', 32); // pitch_deck|business_plan|financial_statements|other
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedBigInteger('size');
            $table->foreignId('uploaded_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('investment_interests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('opportunity_id')->index()->constrained('investment_opportunities')->cascadeOnDelete();
            $table->foreignId('investor_id')->index()->constrained('users')->cascadeOnDelete();
            $table->boolean('wants_documents')->default(false);
            $table->bigInteger('ticket_minor')->nullable();
            $table->text('message')->nullable();
            $table->string('access', 16)->default('none')->index(); // none|requested|granted|declined
            $table->foreignId('decided_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['opportunity_id', 'investor_id']);
        });

        Schema::create('investment_follows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('opportunity_id')->index()->constrained('investment_opportunities')->cascadeOnDelete();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['opportunity_id', 'user_id']);
        });

        // History rows: data-room access (view/download), access decisions and every admin mutation.
        Schema::create('investment_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('opportunity_id')->nullable()->index()->constrained('investment_opportunities')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('action', 40)->index();
            $table->string('subject_type', 32)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::create('company_financial_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('fiscal_year');
            $table->char('currency', 3)->default('XAF');
            $table->bigInteger('revenue_minor')->nullable();
            $table->bigInteger('cost_of_sales_minor')->nullable();
            $table->bigInteger('operating_expenses_minor')->nullable();
            $table->bigInteger('net_profit_minor')->nullable(); // profit before tax
            $table->unsignedInteger('employees')->nullable();
            $table->bigInteger('exports_minor')->nullable();
            $table->bigInteger('investment_minor')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->string('attachment_mime', 64)->nullable();
            $table->string('status', 16)->default('draft')->index(); // draft|submitted|acknowledged|queried
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('submitted_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'fiscal_year']);
            $table->index('fiscal_year');
        });

        Schema::create('company_financial_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->index()->constrained('company_financial_reports')->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->string('status', 16);
            $table->json('snapshot');
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['report_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_financial_revisions');
        Schema::dropIfExists('company_financial_reports');
        Schema::dropIfExists('investment_activity');
        Schema::dropIfExists('investment_follows');
        Schema::dropIfExists('investment_interests');
        Schema::dropIfExists('investment_documents');
        Schema::dropIfExists('investment_opportunities');
        Schema::dropIfExists('investor_profiles');
    }
};
