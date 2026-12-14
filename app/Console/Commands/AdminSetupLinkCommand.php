<?php

namespace App\Console\Commands;

use App\Support\AdminSetup;
use Illuminate\Console\Command;

/** Prints a one-time URL for creating the first Super Admin in the browser. */
class AdminSetupLinkCommand extends Command
{
    protected $signature = 'kairos:admin-setup-link {--hours=24} {--revoke}';

    protected $description = 'Issue (or revoke) a one-time first-admin sign-up link';

    public function handle(): int
    {
        if ($this->option('revoke')) {
            AdminSetup::burn();
            $this->info('Setup link revoked.');

            return self::SUCCESS;
        }
        if (AdminSetup::adminExists()) {
            $this->error('A Super Admin already exists; no link issued.');

            return self::FAILURE;
        }
        $token = AdminSetup::issue(max(1, min(72, (int) $this->option('hours'))));
        $this->line(rtrim(config('app.url'), '/').'/setup/'.$token);

        return self::SUCCESS;
    }
}
