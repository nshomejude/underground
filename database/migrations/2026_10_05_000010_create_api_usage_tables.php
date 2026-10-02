<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per API request (kept ~40 days, then pruned after rollup).
        Schema::create('api_usage', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('token_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('method', 8);
            $table->string('endpoint', 191);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('latency_ms');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'created_at']);
            $table->index(['token_id', 'created_at']);
            $table->index('created_at');
        });

        // Daily rollup per key and endpoint; feeds the member usage view.
        Schema::create('api_usage_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedBigInteger('token_id')->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('method', 8);
            $table->string('endpoint', 191);
            $table->unsignedInteger('requests');
            $table->unsignedInteger('errors');
            $table->unsignedInteger('avg_latency_ms');
            $table->unsignedInteger('max_latency_ms');

            $table->index(['user_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_usage_daily');
        Schema::dropIfExists('api_usage');
    }
};
