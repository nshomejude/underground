<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Companies context: the member company registry and its child records. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('legal_name');
            $table->string('trade_name')->nullable();
            $table->string('registration_number', 64)->nullable()->index(); // RCCM
            $table->text('tax_id')->nullable(); // NIU, encrypted at rest
            $table->string('tax_id_last4', 8)->nullable();
            $table->string('legal_form', 32)->nullable();
            $table->string('size_band', 32)->nullable();
            $table->unsignedInteger('employees_count')->nullable();
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->string('region', 32)->nullable()->index();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->string('website')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('logo_path')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->json('legacy_sectors')->nullable();
            $table->foreignId('source_verification_id')->nullable()->unique()->constrained('company_verifications')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('company_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete(); // a user acts for one company
            $table->string('role', 16); // owner|admin|staff
            $table->timestamps();
        });

        Schema::create('company_sector', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sector_id')->index()->constrained()->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->unique(['company_id', 'sector_id']);
        });

        Schema::create('company_offerings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->string('kind', 16); // product|service
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('category')->nullable();
            $table->string('hs_code', 16)->nullable();
            $table->string('unit', 32)->nullable();
            $table->bigInteger('price_from_minor')->nullable();
            $table->char('currency', 3)->default('XAF');
            $table->boolean('is_export')->default(false);
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('company_people', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->string('full_name');
            $table->string('role', 32); // ceo|director|finance|delegate|contact
            $table->string('title')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_public')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('company_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('region', 32)->nullable();
            $table->string('city')->nullable();
            $table->text('address')->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_headquarters')->default(false);
            $table->timestamps();
        });

        Schema::create('company_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->index()->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 64);
            $table->unsignedBigInteger('size');
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable()->index();
            $table->string('status', 16)->default('pending')->index();
            $table->text('review_note')->nullable();
            $table->foreignId('uploaded_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX companies_legal_name_trgm ON companies USING gin (legal_name gin_trgm_ops)');
            DB::statement('CREATE INDEX companies_trade_name_trgm ON companies USING gin (trade_name gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('company_documents');
        Schema::dropIfExists('company_branches');
        Schema::dropIfExists('company_people');
        Schema::dropIfExists('company_offerings');
        Schema::dropIfExists('company_sector');
        Schema::dropIfExists('company_members');
        Schema::dropIfExists('companies');
    }
};
