<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DevUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
         // Guard: never create a known-password account outside local.
        if (! app()->environment('local')) {
            $this->command->warn('DevUserSeeder skipped: APP_ENV is not "local".');

            return;
        }

        // updateOrCreate matches on email, so running this twice updates the
        // same row instead of failing on the unique email constraint.
        $user = User::updateOrCreate(
            ['email' => 'amiel.dev@gmail.com'],
            [
                'name' => 'Dev User',
                // Hash::make is safe even if your User model has the 'hashed'
                // cast: Laravel detects an already-hashed value and won't hash it twice.
                'password' => Hash::make('password'),

                'email_verified_at' => now(),
            ],
        );

        // So /dev_admin works right after migrate:fresh --seed. Local only, see the guard above.
        $user->forceFill(['is_dev_user' => true])->save();

        // The id isn't guaranteed to be 1 (e.g. if other users already exist),
        // so print it for the .env setting.
        $this->command->info("Dev user ready (id {$user->id}). Set DEV_AUTO_LOGIN_USER_ID={$user->id} in .env");
    }
}
