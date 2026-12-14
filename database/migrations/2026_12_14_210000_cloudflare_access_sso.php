<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('email');
        });
        Schema::table('company_settings', function (Blueprint $table) {
            $table->timestamp('access_synced_at')->nullable();
            $table->string('access_sync_error', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('active'));
        Schema::table('company_settings', fn (Blueprint $table) => $table->dropColumn(['access_synced_at', 'access_sync_error']));
    }
};
