<?php

namespace App\Console\Commands;

use App\Services\BackupManagerService;
use Illuminate\Console\Command;

class BackupCleanupCommand extends Command
{
    protected $signature = 'kairos:backup-cleanup {--days=14 : Keep backups newer than this many days}';

    protected $description = 'Delete database dumps and media archives older than the retention window';

    public function handle(BackupManagerService $backups): int
    {
        $days = max(0, (int) $this->option('days'));
        $deleted = $backups->cleanup($days);
        $this->info("Deleted {$deleted} backup(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
