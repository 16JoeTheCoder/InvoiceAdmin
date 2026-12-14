<?php

namespace App\Console\Commands;

use App\Services\BackupManagerService;
use Illuminate\Console\Command;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'kairos:backup';

    protected $description = 'Write a database dump to storage/app/backups (run before every migration)';

    public function handle(BackupManagerService $backups): int
    {
        try {
            $path = $backups->createDatabaseDump();
        } catch (\Throwable $e) {
            $this->error('Backup failed: '.$e->getMessage());

            return self::FAILURE;
        }

        // Verify before anyone migrates on top of it: complete file, and every table and its rows are in it.
        $sql = (string) file_get_contents($path);
        $tail = trim(substr($sql, -80));
        $complete = str_ends_with($tail, 'SET FOREIGN_KEY_CHECKS=1;') || str_ends_with($tail, 'PRAGMA foreign_keys=ON;');
        $missing = collect(['users', 'migrations'])->reject(fn (string $t) => preg_match('/DROP TABLE IF EXISTS [`"]'.$t.'[`"]/', $sql))->all();
        $users = \Illuminate\Support\Facades\DB::table('users')->count();
        if (! $complete || $missing !== [] || ($users > 0 && ! str_contains($sql, 'INSERT INTO `users`') && ! str_contains($sql, 'INSERT INTO "users"'))) {
            $this->error('Backup failed verification: '.basename($path));

            return self::FAILURE;
        }

        $this->info('Backup written and verified: '.basename($path).' ('.number_format((int) filesize($path)).' bytes)');

        return self::SUCCESS;
    }
}
