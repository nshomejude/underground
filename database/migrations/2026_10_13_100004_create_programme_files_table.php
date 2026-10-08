<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uploaded programme files: brochure (PDF), video poster, documents and partner entries
 * (name, link, optional resized logo). Files live on the private documents disk and are
 * only streamed through ProgrammeFileController (looked up by id, never by path).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programme_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('title', 200)->nullable();
            $table->string('disk', 40)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('original_name', 255)->nullable();
            $table->string('mime', 120)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('partner_url', 500)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->index(['project_id', 'kind', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programme_files');
    }
};
