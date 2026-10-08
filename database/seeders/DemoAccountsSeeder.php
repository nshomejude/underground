<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Extra demo accounts for the one-click demo login (config/demo.php):
 * a staff admin without finance access, to compare with the finance admin.
 * Idempotent; refuses to run in production.
 */
class DemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('DemoAccountsSeeder does not run in production.');

            return;
        }

        $staff = User::query()->firstOrCreate(
            ['email' => 'staff@fecapme.example'],
            ['name' => 'Staff Admin', 'password' => Hash::make('admin-password'), 'email_verified_at' => now()],
        );
        $staff->forceFill(['is_admin' => true, 'is_finance' => false])->save();
    }
}
