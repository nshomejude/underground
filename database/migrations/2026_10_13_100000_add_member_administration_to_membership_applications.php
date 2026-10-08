<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin member detail (design-13): an approved application is the member.
 *  - standing: the member's administrative standing after approval
 *    (active | suspended | revoked | archived), with the reason and time of
 *    the last change; distinct from the application review status;
 *  - account_manager_id: the staff user who looks after the member;
 *  - member_notes: internal staff notes, never shown to the member.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membership_applications', function (Blueprint $table): void {
            $table->string('standing', 16)->default('active');
            $table->text('standing_reason')->nullable();
            $table->timestamp('standing_changed_at')->nullable();
            $table->foreignId('account_manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->index('standing');
        });

        Schema::create('member_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('membership_application_id')->constrained('membership_applications')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['membership_application_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_notes');

        Schema::table('membership_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('account_manager_id');
            $table->dropIndex(['standing']);
            $table->dropColumn(['standing', 'standing_reason', 'standing_changed_at']);
        });
    }
};
