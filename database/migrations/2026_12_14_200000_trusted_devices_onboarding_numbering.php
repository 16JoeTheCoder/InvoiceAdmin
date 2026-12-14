<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->char('token_hash', 64)->unique();
            $t->string('user_agent', 255)->nullable();
            $t->string('last_ip', 45)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
        });

        Schema::table('company_settings', function (Blueprint $t) {
            $t->string('invoice_number_pattern', 60)->default('{MR}-T-{N}');
            $t->string('invoice_number_reset', 10)->default('never');
            $t->unsignedBigInteger('invoice_next_number')->default(1);
            $t->string('invoice_number_period', 7)->default('');
            $t->boolean('invoice_numbering_confirmed')->default(false);
            $t->string('favicon_path')->nullable();
            $t->string('brand_mark', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn([
            'invoice_number_pattern', 'invoice_number_reset', 'invoice_next_number', 'invoice_number_period',
            'invoice_numbering_confirmed', 'favicon_path', 'brand_mark',
        ]));
        Schema::dropIfExists('trusted_devices');
    }
};
