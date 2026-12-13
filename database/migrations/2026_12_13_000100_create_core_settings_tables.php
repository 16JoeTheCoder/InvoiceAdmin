<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('npwp_16', 16)->nullable();
            $t->string('nitku_22', 22)->nullable();
            $t->text('address')->nullable();
            $t->string('phone')->nullable();
            $t->string('email')->nullable();
            $t->string('logo_path')->nullable();
            $t->string('bank_name')->nullable();
            $t->string('bank_account')->nullable();
            $t->string('bank_holder')->nullable();
            $t->string('default_trx_code', 2)->default('04');
            $t->string('invoice_prefix')->default('INV');
            $t->string('sj_prefix')->default('SJ');
            $t->timestamps();
        });

        Schema::create('erp_modules', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->string('name');
            $t->string('category');
            $t->text('description')->nullable();
            $t->boolean('is_enabled')->default(true);
            $t->boolean('is_core')->default(false);
            $t->unsignedInteger('sort_order')->default(0);
            $t->json('settings_json')->nullable();
            $t->timestamps();
        });

        Schema::create('ui_preferences', function (Blueprint $t) {
            $t->id();
            $t->string('brand_primary_hex', 7)->default('#2F5BEA');
            $t->string('brand_accent_hex', 7)->default('#0E9F6E');
            $t->string('default_theme_mode')->default('system');
            $t->string('sidebar_layout')->default('expanded');
            $t->json('navigation_labels_json')->nullable();
            $t->string('pdf_template_style')->default('executive_minimal');
            $t->string('pdf_stamp_path')->nullable();
            $t->string('pdf_signature_path')->nullable();
            $t->text('pdf_footer_terms')->nullable();
            $t->json('doc_numbering_patterns_json')->nullable();
            $t->timestamps();
        });

        Schema::create('custom_field_definitions', function (Blueprint $t) {
            $t->id();
            $t->string('entity_type');
            $t->string('field_key');
            $t->string('label');
            $t->string('field_type')->default('text');
            $t->json('options_json')->nullable();
            $t->boolean('is_required')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['entity_type', 'field_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_definitions');
        Schema::dropIfExists('ui_preferences');
        Schema::dropIfExists('erp_modules');
        Schema::dropIfExists('company_settings');
    }
};
