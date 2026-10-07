<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Infrastructure\Persistence\Eloquent\Models\MembershipApplicationRecord;
use Tests\TestCase;

final class LowercaseEmailTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'correct-horse-battery-staple';

    public function test_registration_stores_the_email_lowercased(): void
    {
        $this->post('/register', [
            'name' => 'Foo', 'email' => 'Foo@Example.com', 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD, 'terms' => '1',
        ])->assertRedirect(route('account.show'));

        $this->assertSame('foo@example.com', User::query()->sole()->email);
    }

    public function test_registration_rejects_a_duplicate_in_another_case(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $this->from('/register')->post('/register', [
            'name' => 'Foo', 'email' => 'TAKEN@example.com', 'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD, 'terms' => '1',
        ])->assertSessionHasErrors('email');

        $this->assertSame(1, User::query()->count());
    }

    public function test_login_ignores_email_case(): void
    {
        User::factory()->create(['email' => 'Foo@Example.com', 'password' => self::PASSWORD]);

        $this->post('/login', ['email' => 'FOO@example.com', 'password' => self::PASSWORD]);

        $this->assertAuthenticated();
    }

    public function test_password_reset_link_ignores_email_case(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'foo@example.com']);

        $this->post(route('password.email'), ['email' => 'FOO@Example.com']);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_models_lowercase_email_on_write(): void
    {
        $user = User::factory()->create(['email' => '  Mixed@Case.COM ']);
        $record = new MembershipApplicationRecord;
        $record->email = 'Apply@Example.COM';

        $this->assertSame('mixed@case.com', $user->email);
        $this->assertSame('apply@example.com', $record->email);
    }

    public function test_migration_lowercases_existing_emails_and_refuses_case_collisions(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['email' => 'Old@Example.COM']);
        $migration = require database_path('migrations/2026_10_07_100003_lowercase_emails.php');

        $migration->up();
        $this->assertSame('old@example.com', DB::table('users')->where('id', $user->id)->value('email'));

        $twin = User::factory()->create();

        if (DB::getDriverName() === 'pgsql') {
            // email is citext on PostgreSQL: the database itself refuses a case-only twin.
            $this->expectException(UniqueConstraintViolationException::class);
            DB::table('users')->where('id', $twin->id)->update(['email' => 'OLD@example.com']);

            return;
        }

        DB::table('users')->where('id', $twin->id)->update(['email' => 'OLD@example.com']);
        $this->expectException(\RuntimeException::class);
        $migration->up();
    }

    public function test_no_lower_email_lookups_remain(): void
    {
        $root = dirname(__DIR__, 3);
        $hits = [];
        foreach (['app', 'src'] as $dir) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$dir));
            foreach ($files as $file) {
                if ($file->isFile() && str_ends_with($file->getFilename(), '.php')
                    && preg_match('/lower\(\s*(\w+\.)?email\b/i', (string) file_get_contents($file->getPathname()))) {
                    $hits[] = $file->getPathname();
                }
            }
        }

        $this->assertSame([], $hits);
    }
}
