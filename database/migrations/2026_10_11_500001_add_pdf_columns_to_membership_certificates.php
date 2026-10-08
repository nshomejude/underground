<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Issued membership certificate PDFs are stored like petition certificates: path, SHA-256 and HMAC signature. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_certificates', function (Blueprint $table): void {
            $table->string('pdf_path')->nullable();
            $table->char('pdf_sha256', 64)->nullable();
            $table->char('pdf_signature', 64)->nullable();
            $table->char('pdf_data_hash', 64)->nullable(); // hash of the printed facts; a change triggers re-issue
            $table->timestamp('pdf_issued_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('membership_certificates', function (Blueprint $table): void {
            $table->dropColumn(['pdf_path', 'pdf_sha256', 'pdf_signature', 'pdf_data_hash', 'pdf_issued_at']);
        });
    }
};
