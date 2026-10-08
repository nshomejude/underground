<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Data-room documents are for the company's owner/admin (and granted investors) by default.
 * The owner/admin can open a given document to the company's staff role as well.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_documents', function (Blueprint $table): void {
            $table->boolean('staff_visible')->default(false)->after('size');
        });
    }

    public function down(): void
    {
        Schema::table('investment_documents', function (Blueprint $table): void {
            $table->dropColumn('staff_visible');
        });
    }
};
