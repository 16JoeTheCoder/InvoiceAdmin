<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/** Who can sign in: email, role, active, 2FA set up (no secrets shown). */
class ListUsersCommand extends Command
{
    protected $signature = 'kairos:users';

    protected $description = 'List ERP users';

    public function handle(): int
    {
        $this->table(['Email', 'Role', 'Active', '2FA', 'Google'], User::query()->with('roles')->orderBy('id')->get()->map(fn (User $u) => [
            $u->email, $u->roles->pluck('name')->join(', '), $u->active ? 'yes' : 'no', filled($u->app_authentication_secret) ? 'yes' : 'no', filled($u->google_id) ? 'linked' : 'no',
        ]));

        return self::SUCCESS;
    }
}
