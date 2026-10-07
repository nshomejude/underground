<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** On PostgreSQL users.email is citext, so uniqueness ignores case at the database level. */
final class CaseInsensitiveEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('citext emails are PostgreSQL-only (run with phpunit.pgsql.xml).');
        }
    }

    public function test_the_database_rejects_an_email_differing_only_in_case(): void
    {
        User::factory()->create(['email' => 'a@x.com']);

        $this->expectException(UniqueConstraintViolationException::class);

        DB::table('users')->insert([
            'name' => 'Other', 'email' => 'A@x.com', 'password' => 'x',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_registration_reports_the_email_as_taken_regardless_of_case(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);

        $this->from('/register')->post('/register', [
            'name' => 'Ada Lovelace',
            'email' => 'ADA@Example.com',
            'password' => 'a-strong-passphrase-1',
            'password_confirmation' => 'a-strong-passphrase-1',
            'terms' => '1',
        ])->assertRedirect('/register')->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->count());
    }
}
