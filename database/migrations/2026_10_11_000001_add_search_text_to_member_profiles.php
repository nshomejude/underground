<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Directory search column: display_name, the user's name, headline and organisation
 * name, newline-separated (App\Models\MemberProfile::searchTextFor keeps it current).
 * One column lets PostgreSQL answer `search_text ILIKE '%q%'` from a single trigram
 * index (next migration) instead of an OR whose users.name arm disabled every index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->text('search_text')->nullable();
        });

        $nl = DB::getDriverName() === 'pgsql' ? 'E\'\\n\'' : 'char(10)';
        DB::statement("UPDATE member_profiles SET search_text =
            coalesce(display_name, '') || {$nl} ||
            coalesce((SELECT u.name FROM users u WHERE u.id = member_profiles.user_id), '') || {$nl} ||
            coalesce(headline, '') || {$nl} || coalesce(organisation_name, '')");
    }

    public function down(): void
    {
        Schema::table('member_profiles', function (Blueprint $table): void {
            $table->dropColumn('search_text');
        });
    }
};
