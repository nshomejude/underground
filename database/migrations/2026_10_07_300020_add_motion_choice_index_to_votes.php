<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tallies group votes by choice per motion; this index covers that aggregate. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('votes', function (Blueprint $table): void {
            $table->index(['motion_id', 'choice']);
        });
    }

    public function down(): void
    {
        Schema::table('votes', function (Blueprint $table): void {
            $table->dropIndex(['motion_id', 'choice']);
        });
    }
};
