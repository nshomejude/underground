<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin replacements for the named photo slots of the public pages (config/media_slots.php). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_slots', function (Blueprint $table): void {
            $table->string('slot', 60)->primary();
            $table->string('disk', 40);
            $table->string('path', 255);
            $table->string('credit', 300);
            $table->string('original_name', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_slots');
    }
};
