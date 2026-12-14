<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\CloudflareAccess;
use Illuminate\Console\Command;

/** Who can sign in: email, role, active, 2FA set up (no secrets shown). `--sync` also pushes the Google sign-in list. */
class ListUsersCommand extends Command
{
    protected $signature = 'kairos:users {--sync : Push active users to the Cloudflare Access group}';

    protected $description = 'List ERP users (and optionally sync the Cloudflare Access allow list)';

    public function handle(): int
    {
        $this->table(['Email', 'Role', 'Active', '2FA'], User::query()->with('roles')->orderBy('id')->get()->map(fn (User $u) => [
            $u->email, $u->roles->pluck('name')->join(', '), $u->active ? 'yes' : 'no', filled($u->app_authentication_secret) ? 'yes' : 'no',
        ]));

        if ($this->option('sync')) {
            if (! CloudflareAccess::syncEnabled()) {
                $this->warn('Sync not configured (CF_ACCESS_API_TOKEN / ACCOUNT_ID / GROUP_ID missing).');

                return self::SUCCESS;
            }
            $ok = CloudflareAccess::syncGroup();
            $this->line($ok ? 'Access sync OK' : 'Access sync FAILED: '.\App\Models\CompanySetting::current()->access_sync_error);

            return $ok ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
