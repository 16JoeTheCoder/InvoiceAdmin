<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Creates (or promotes) a Super Admin. The password is typed at a hidden prompt, never passed as an argument. */
class CreateAdminCommand extends Command
{
    protected $signature = 'kairos:create-admin {email} {--name=Admin}';

    protected $description = 'Create the first Super Admin user (prompts for the password)';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('That is not a valid email address.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password (min 12 characters)');
        if (strlen($password) < 12 || $password !== (string) $this->secret('Repeat password')) {
            $this->error('Passwords must match and be at least 12 characters.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(['email' => $email], ['name' => (string) $this->option('name'), 'password' => $password]);
        $user->assignRole('Super Admin');
        $this->info("Super Admin ready: {$email}");

        return self::SUCCESS;
    }
}
