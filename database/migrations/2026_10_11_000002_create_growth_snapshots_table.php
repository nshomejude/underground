<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Partner-safe growth aggregates, rebuilt on a schedule (investment:snapshot-growth). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('group_by', 16);
            $table->unsignedSmallInteger('fiscal_year');
            $table->json('payload');
            $table->timestamp('computed_at');
            $table->unique(['group_by', 'fiscal_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_snapshots');
    }
};
