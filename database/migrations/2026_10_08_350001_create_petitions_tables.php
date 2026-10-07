<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('petitions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->string('summary', 500);
            $table->text('demands');
            $table->string('target_authority', 160);
            $table->string('category', 60)->nullable()->index();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('status', 20)->default('draft');
            $table->string('outcome', 20)->nullable();
            $table->unsignedInteger('signature_goal');
            $table->unsignedInteger('signatures_count')->default(0);
            $table->timestamp('closes_at');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->text('delivery_note')->nullable();
            $table->string('moderation_note', 500)->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_by');
            $table->index('moderated_by');
            $table->index(['status', 'closes_at']);
        });

        Schema::create('petition_signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('petition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('company_id')->nullable()->index();
            $table->string('signer_name', 160);
            $table->string('signer_role', 120)->nullable();
            $table->string('comment', 500)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('signed_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            // One signature per member (per company once the Companies context lands).
            $table->unique(['petition_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('petition_certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('petition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('signature_id')->nullable()->unique()->constrained('petition_signatures')->nullOnDelete();
            $table->string('kind', 20); // petition_record | signatory
            $table->string('serial', 40)->nullable()->unique();
            $table->string('verify_token', 64)->unique();
            $table->char('content_hash', 64);
            $table->string('pdf_path', 255)->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->char('signature', 64)->nullable();
            $table->unsignedInteger('signatures_count')->default(0);
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoked_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['petition_id', 'kind']);
        });

        Schema::create('petition_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('petition_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('petition_id');
            $table->index('actor_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            // At most one whole-petition record certificate per petition.
            DB::statement("CREATE UNIQUE INDEX petition_certificates_one_record ON petition_certificates (petition_id) WHERE kind = 'petition_record'");
            DB::statement("CREATE INDEX petitions_open_due ON petitions (closes_at) WHERE status = 'open'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('petition_history');
        Schema::dropIfExists('petition_certificates');
        Schema::dropIfExists('petition_signatures');
        Schema::dropIfExists('petitions');
    }
};
