<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

class BackupManagerService
{
    private const INSERT_CHUNK = 200;

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    public function createDatabaseDump(): string
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $isMysql = in_array($driver, ['mysql', 'mariadb'], true);
        $pdo = $connection->getPdo();
        $quoteId = fn (string $id) => $isMysql ? '`'.str_replace('`', '``', $id).'`' : '"'.str_replace('"', '""', $id).'"';
        $path = $this->directory().'/db-'.now()->format('Ymd-His').'.sql';
        $out = fopen($path, 'wb');

        fwrite($out, "-- Kairos ERP database dump ({$driver}) ".now()->toIso8601String()."\n");
        fwrite($out, $isMysql ? "SET FOREIGN_KEY_CHECKS=0;\nSET NAMES utf8mb4;\n\n" : "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");

        foreach ($this->tables($driver) as $table) {
            $create = $this->createStatement($driver, $table);
            fwrite($out, 'DROP TABLE IF EXISTS '.$quoteId($table).";\n{$create};\n");

            $rows = [];
            $columns = null;
            foreach (DB::table($table)->cursor() as $row) {
                $row = (array) $row;
                $columns ??= implode(', ', array_map($quoteId, array_keys($row)));
                $rows[] = '('.implode(', ', array_map(fn ($v) => match (true) {
                    $v === null => 'NULL',
                    is_int($v) || is_float($v) => (string) $v,
                    is_bool($v) => $v ? '1' : '0',
                    default => $pdo->quote((string) $v),
                }, $row)).')';
                if (count($rows) === self::INSERT_CHUNK) {
                    fwrite($out, 'INSERT INTO '.$quoteId($table)." ({$columns}) VALUES\n".implode(",\n", $rows).";\n");
                    $rows = [];
                }
            }
            if ($rows !== []) {
                fwrite($out, 'INSERT INTO '.$quoteId($table)." ({$columns}) VALUES\n".implode(",\n", $rows).";\n");
            }
            fwrite($out, "\n");
        }

        fwrite($out, $isMysql ? "SET FOREIGN_KEY_CHECKS=1;\n" : "COMMIT;\nPRAGMA foreign_keys=ON;\n");
        fclose($out);

        return $path;
    }

    public function createMediaArchive(): string
    {
        $source = storage_path('app/public');
        $path = $this->directory().'/media-'.now()->format('Ymd-His').'.zip';
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException("Cannot create {$path}");
        }
        $zip->addEmptyDir('public');
        if (is_dir($source)) {
            foreach (File::allFiles($source, true) as $file) {
                $zip->addFile($file->getPathname(), 'public/'.str_replace('\\', '/', $file->getRelativePathname()));
            }
        }
        $zip->close();

        return $path;
    }

    /** @return list<array{key: string, name: string, type: string, size: int, created_at: int}> */
    public function listBackups(): array
    {
        $files = [];
        foreach (File::files($this->directory()) as $file) {
            if (! in_array($file->getExtension(), ['sql', 'zip'], true)) {
                continue;
            }
            $files[] = [
                'key' => $file->getFilename(),
                'name' => $file->getFilename(),
                'type' => $file->getExtension() === 'sql' ? 'Database' : 'Media',
                'size' => $file->getSize(),
                'created_at' => $file->getMTime(),
            ];
        }
        usort($files, fn ($a, $b) => [$b['created_at'], $b['name']] <=> [$a['created_at'], $a['name']]);

        return $files;
    }

    public function path(string $file): ?string
    {
        $name = basename($file);
        $path = $this->directory().'/'.$name;

        return $name !== '' && preg_match('/\.(sql|zip)$/', $name) && is_file($path) ? $path : null;
    }

    public function delete(string $file): bool
    {
        $path = $this->path($file);

        return $path !== null && File::delete($path);
    }

    public function cleanup(int $keepDays = 14): int
    {
        $cutoff = now()->subDays($keepDays)->getTimestamp();
        $deleted = 0;
        foreach ($this->listBackups() as $backup) {
            if ($backup['created_at'] < $cutoff && $this->delete($backup['name'])) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @return list<string> */
    private function tables(string $driver): array
    {
        return collect(Schema::getTables(Schema::getCurrentSchemaName()))
            ->pluck('name')
            ->reject(fn (string $name) => $driver === 'sqlite' && str_starts_with($name, 'sqlite_'))
            ->values()
            ->all();
    }

    private function createStatement(string $driver, string $table): string
    {
        if ($driver === 'mysql' || $driver === 'mariadb') {
            $row = (array) DB::selectOne('SHOW CREATE TABLE `'.str_replace('`', '``', $table).'`');

            return (string) ($row['Create Table'] ?? array_values($row)[1]);
        }
        if ($driver === 'sqlite') {
            return (string) DB::selectOne("select sql from sqlite_master where type = 'table' and name = ?", [$table])->sql;
        }

        throw new \RuntimeException("Database dump does not support the {$driver} driver");
    }
}
