<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Programme detail content (tagline, objectives, activities, partners, documents, FAQ...) on projects. */
return new class extends Migration
{
    private const COLUMNS = [
        'tagline', 'features', 'objectives', 'activities', 'partners', 'video_url', 'video_poster', 'brochure_path',
        'launch_date', 'duration', 'zone', 'target_audience', 'contact_email', 'faq', 'documents',
    ];

    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->string('tagline', 255)->nullable();
            $table->json('features')->nullable();
            $table->json('objectives')->nullable();
            $table->json('activities')->nullable();
            $table->json('partners')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->string('video_poster', 500)->nullable();
            $table->string('brochure_path', 500)->nullable();
            $table->date('launch_date')->nullable();
            $table->string('duration', 120)->nullable();
            $table->string('zone', 160)->nullable();
            $table->string('target_audience', 255)->nullable();
            $table->string('contact_email', 190)->nullable();
            $table->json('faq')->nullable();
            $table->json('documents')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }
};
