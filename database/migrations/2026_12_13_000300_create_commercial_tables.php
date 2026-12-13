<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name'); // OEM, Distributor, Gold Dealer, Retail
            $t->decimal('default_discount_pct', 5, 2)->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('price_list_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->decimal('price', 18, 2);
            $t->timestamps();
            $t->unique(['price_list_id', 'product_id']);
        });

        Schema::create('sales_reps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->string('commission_type')->default('flat'); // flat|tiered
            $t->decimal('commission_rate', 5, 2)->default(0);
            $t->json('commission_tiers_json')->nullable(); // [{min: "0", rate: "1.5"}, ...]
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('type')->default('b2b'); // b2b|b2c
            $t->string('npwp_16', 16)->nullable();
            $t->string('nitku_22', 22)->nullable();
            $t->string('id_type')->default('TIN'); // TIN|NIK|PASSPORT
            $t->string('id_number')->nullable(); // NIK or passport number for non-TIN buyers
            $t->text('address')->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->unsignedInteger('payment_terms_days')->default(30);
            $t->decimal('credit_limit', 18, 2)->default(0);
            $t->boolean('is_taxable')->default(true);
            $t->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('sales_rep_id')->nullable()->constrained()->nullOnDelete();
            $t->json('custom_fields_json')->nullable();
            $t->timestamps();
        });

        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('sales_rep_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('draft'); // draft|sent|accepted|rejected|converted|expired
            $t->date('issue_date');
            $t->date('valid_until')->nullable();
            $t->string('trx_code', 2)->default('04');
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('discount_total', 18, 2)->default(0);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('quotation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->string('description')->nullable();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 2);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('line_total', 18, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('sales_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('sales_rep_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('open'); // open|invoiced|cancelled
            $t->date('order_date');
            $t->string('trx_code', 2)->default('04');
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('discount_total', 18, 2)->default(0);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0);
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('sales_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->string('description')->nullable();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 2);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('line_total', 18, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('invoice_number')->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('sales_rep_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('draft')->index(); // draft|sent|partial|paid|overdue|void
            $t->date('issue_date');
            $t->date('due_date');
            $t->timestamp('finalized_at')->nullable();
            $t->string('trx_code', 2)->default('04');
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('discount_total', 18, 2)->default(0);
            $t->decimal('dpp_tax_base', 18, 2)->default(0);
            $t->decimal('other_tax_base', 18, 2)->default(0);
            $t->decimal('vat_rate', 5, 2)->default(12);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0);
            $t->decimal('paid_amount', 18, 2)->default(0);
            $t->decimal('cogs_total', 18, 2)->default(0);
            $t->string('nsfp_status')->default('unexported')->index(); // unexported|exported|uploaded
            $t->string('nsfp_number')->nullable();
            $t->text('notes')->nullable();
            $t->json('custom_fields_json')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            $t->string('description')->nullable();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 2);
            $t->decimal('discount', 18, 2)->default(0);
            $t->decimal('tax_base', 18, 2)->default(0);
            $t->decimal('other_tax_base', 18, 2)->default(0);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('line_total', 18, 2)->default(0);
            $t->decimal('unit_cogs', 18, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('delivery_notes', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->date('delivery_date');
            $t->string('driver_name')->nullable();
            $t->string('vehicle_plate')->nullable();
            $t->string('status')->default('prepared'); // prepared|shipped|delivered
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('invoice_id')->constrained();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('status')->default('draft'); // draft|posted
            $t->date('issue_date');
            $t->string('reason')->nullable();
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('other_tax_base', 18, 2)->default(0);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0);
            $t->decimal('cogs_total', 18, 2)->default(0);
            $t->timestamp('posted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('credit_note_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('invoice_item_id')->nullable()->constrained()->nullOnDelete();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 2);
            $t->decimal('unit_cogs', 18, 2)->default(0);
            $t->decimal('line_total', 18, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained();
            $t->date('payment_date');
            $t->decimal('amount', 18, 2);
            $t->string('method')->default('bank_transfer'); // bank_transfer|cash|giro|other
            $t->string('bank_ref')->nullable();
            $t->string('status')->default('confirmed'); // confirmed|reversed
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('bank_mutations', function (Blueprint $t) {
            $t->id();
            $t->date('txn_date');
            $t->string('description');
            $t->string('branch')->nullable();
            $t->decimal('amount', 18, 2);
            $t->string('direction', 2); // CR|DB
            $t->decimal('balance', 18, 2)->nullable();
            $t->string('row_hash', 64)->unique();
            $t->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status')->default('unmatched'); // unmatched|matched|ignored
            $t->timestamps();
        });

        Schema::create('commission_ledgers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_rep_id')->constrained()->cascadeOnDelete();
            $t->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $t->string('period', 7); // YYYY-MM
            $t->decimal('base_amount', 18, 2);
            $t->decimal('rate', 5, 2);
            $t->decimal('amount', 18, 2);
            $t->string('status')->default('accrued'); // accrued|approved|paid
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->unique(['sales_rep_id', 'invoice_id']);
        });
    }

    public function down(): void
    {
        foreach (['commission_ledgers', 'bank_mutations', 'payments', 'credit_note_items', 'credit_notes', 'delivery_notes', 'invoice_items', 'invoices', 'sales_order_items', 'sales_orders', 'quotation_items', 'quotations', 'customers', 'sales_reps', 'price_list_items', 'price_lists'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
