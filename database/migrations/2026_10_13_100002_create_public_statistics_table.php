<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public marketing figures: per key, "live" (computed from real data) or "manual"
 * (admin value + "as of" date). No row = default mode (live where a source exists).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_statistics', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->string('mode', 10)->default('live');
            $table->string('value', 20)->nullable();
            $table->date('as_of')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_statistics');
    }
};
