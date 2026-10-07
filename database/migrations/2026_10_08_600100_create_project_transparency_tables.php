<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Projects transparency child tables: milestones, KPIs (+history), beneficiaries, updates, contributions, expenses, history. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('title');
            $table->date('due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index('project_id');
        });

        Schema::create('project_kpis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name');
            $table->string('unit', 40)->default('');
            $table->decimal('baseline', 18, 2)->default(0);
            $table->decimal('target', 18, 2);
            $table->decimal('current', 18, 2)->default(0);
            $table->date('as_of')->nullable();
            $table->timestamps();
            $table->index('project_id');
        });

        Schema::create('project_kpi_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_kpi_id')->constrained('project_kpis')->cascadeOnDelete();
            $table->decimal('value', 18, 2);
            $table->date('as_of');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index('project_kpi_id');
            $table->index('recorded_by');
        });

        Schema::create('project_beneficiary_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            // smes | jobs | women_led | youth_led | region (with label = region name)
            $table->string('category', 30);
            $table->string('label')->default('');
            $table->unsignedInteger('planned')->default(0);
            $table->unsignedInteger('actual')->default(0);
            $table->timestamps();
            $table->unique(['project_id', 'category', 'label']);
            $table->index('project_id');
        });

        Schema::create('project_beneficiaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedBigInteger('company_id')->nullable(); // Companies context id (no FK: other context)
            $table->string('region')->nullable();
            $table->boolean('consent_public')->default(false);
            $table->timestamps();
            $table->index('project_id');
            $table->index('company_id');
        });

        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index('project_id');
            $table->index('author_id');
        });

        Schema::create('project_update_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_update_id')->constrained('project_updates')->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->timestamps();
            $table->index('project_update_id');
        });

        Schema::create('project_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('intent_id', 40)->nullable()->unique();
            $table->foreignId('member_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('display_name')->nullable();
            $table->boolean('is_anonymous')->default(true);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('source', 10)->default('online'); // online | manual | grant
            $table->string('status', 12)->default('pending'); // pending | confirmed | failed
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'status']);
            $table->index('member_id');
        });

        Schema::create('project_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3)->default('XAF');
            $table->string('category', 40);
            $table->string('supplier')->nullable();
            $table->string('description', 500);
            $table->date('spent_on');
            $table->string('receipt_path')->nullable();
            $table->string('status', 20)->default('recorded'); // pending_approval | recorded
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('recorded_at')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'status']);
            $table->index('recorded_by');
            $table->index('approved_by');
        });

        Schema::create('project_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60);
            $table->text('details')->nullable(); // JSON
            $table->timestamp('created_at')->nullable();
            $table->index('project_id');
            $table->index('actor_id');
        });
    }

    public function down(): void
    {
        foreach (['project_history', 'project_expenses', 'project_contributions', 'project_update_attachments', 'project_updates',
            'project_beneficiaries', 'project_beneficiary_reports', 'project_kpi_readings', 'project_kpis', 'project_milestones'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
