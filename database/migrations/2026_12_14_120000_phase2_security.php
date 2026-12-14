<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
        });

        // Receipts and bill scans move from the public disk (web-reachable) to the private disk.
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        foreach (['expenses', 'vendor_bills'] as $table) {
            if (! Schema::hasColumn($table, 'receipt_path')) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull('receipt_path')->pluck('receipt_path') as $path) {
                if ($path === '' || $private->exists($path) || ! $public->exists($path)) {
                    continue;
                }
                $private->writeStream($path, $public->readStream($path));
                $public->delete($path);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']);
        });
    }
};
