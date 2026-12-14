<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Phase 2: pricing engine fields, document templates, themes, locale, API keys. Forward-only, keeps existing data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('type')->default('invoice'); // invoice|surat_jalan
            $t->string('source')->default('builder'); // builder|xlsx|library
            $t->json('blocks_json')->nullable();
            $t->json('sheet_json')->nullable();
            $t->json('settings_json')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        Schema::table('invoices', function (Blueprint $t) {
            $t->string('invoice_discount_type', 10)->nullable()->after('trx_code'); // percent|amount
            $t->decimal('invoice_discount_value', 18, 4)->nullable()->after('invoice_discount_type');
            $t->decimal('target_total', 18, 2)->nullable()->after('invoice_discount_value');
            $t->boolean('price_includes_tax')->default(false)->after('target_total');
            $t->decimal('rounding_adjustment', 18, 2)->default(0)->after('vat_amount');
            $t->foreignId('document_template_id')->nullable()->after('notes')->constrained()->nullOnDelete();
            $t->json('template_snapshot_json')->nullable()->after('document_template_id');
            $t->json('warnings_json')->nullable()->after('template_snapshot_json');
        });

        Schema::table('invoice_items', function (Blueprint $t) {
            $t->decimal('entered_unit_price', 18, 2)->nullable()->after('unit_price');
            $t->decimal('discount_percent', 7, 4)->nullable()->after('entered_unit_price');
            $t->decimal('line_discount', 18, 2)->default(0)->after('discount_percent');
            $t->decimal('invoice_discount_share', 18, 2)->default(0)->after('discount');
        });
        // Existing lines: their whole discount was typed per line.
        DB::table('invoice_items')->update(['line_discount' => DB::raw('discount')]);

        Schema::table('company_settings', function (Blueprint $t) {
            $t->string('rounding_step', 10)->default('0.01');
            $t->string('rounding_mode', 10)->default('half_up');
            $t->decimal('max_discount_percent', 5, 2)->nullable();
            $t->string('sales_email')->nullable();
            $t->string('sales_whatsapp')->nullable();
        });

        Schema::table('ui_preferences', function (Blueprint $t) {
            $t->string('theme', 20)->default('steel');
            $t->string('locale', 5)->default('en');
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('theme', 20)->nullable();
            $t->string('locale', 5)->nullable();
        });

        Schema::create('api_keys', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('prefix', 12)->unique();
            $t->string('token_hash', 64)->unique();
            $t->json('scopes_json')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_used_at')->nullable();
            $t->unsignedInteger('use_count')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['theme', 'locale']));
        Schema::table('ui_preferences', fn (Blueprint $t) => $t->dropColumn(['theme', 'locale']));
        Schema::table('company_settings', fn (Blueprint $t) => $t->dropColumn(['rounding_step', 'rounding_mode', 'max_discount_percent', 'sales_email', 'sales_whatsapp']));
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn(['entered_unit_price', 'discount_percent', 'line_discount', 'invoice_discount_share']));
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropConstrainedForeignId('document_template_id');
            $t->dropColumn(['invoice_discount_type', 'invoice_discount_value', 'target_total', 'price_includes_tax', 'rounding_adjustment', 'template_snapshot_json', 'warnings_json']);
        });
        Schema::dropIfExists('document_templates');
    }
};
