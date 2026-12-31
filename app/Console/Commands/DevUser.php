<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * The only way to give somebody the admin panel. There is no button for it in the panel and no API
 * route, so nobody can reach it from a browser.
 */
class DevUser extends Command
{
    protected $signature = 'dev-user {email : An account that already exists} {--remove : Take the access away}';

    protected $description = 'Give an account access to the admin panel (/dev_admin)';

    public function handle(): int
    {
        $user = User::firstWhere('email', Str::lower((string) $this->argument('email')));

        if ($user === null) {
            $this->error('There is no account with that email. Register it in the web app first.');

            return self::FAILURE;
        }

        // forceFill: is_dev_user is left out of $fillable, so no form can ever set it.
        $user->forceFill(['is_dev_user' => ! $this->option('remove')])->save();
        $this->info($user->is_dev_user ? "{$user->email} can open /dev_admin." : "{$user->email} can't open /dev_admin any more.");

        return self::SUCCESS;
    }
}
