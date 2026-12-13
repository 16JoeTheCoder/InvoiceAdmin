<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->text('address')->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->foreignId('parent_id')->nullable()->constrained('product_categories')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('sku')->unique();
            $t->string('name');
            $t->foreignId('product_category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('brand')->nullable()->index();
            $t->string('tire_size')->nullable()->index();
            $t->string('load_speed_index')->nullable();
            $t->string('unit_code_um')->default('UM.0018');
            $t->string('hs_code')->nullable();
            $t->decimal('weight_kg', 10, 3)->default(0);
            $t->decimal('buy_price_wac', 18, 2)->default(0);
            $t->decimal('sell_price_b2b', 18, 2)->default(0);
            $t->decimal('sell_price_b2c', 18, 2)->default(0);
            $t->integer('min_stock_alert')->default(0);
            $t->boolean('is_taxable')->default(true);
            $t->boolean('active')->default(true);
            $t->json('custom_fields_json')->nullable();
            $t->timestamps();
        });

        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->integer('qty_on_hand')->default(0);
            $t->integer('qty_reserved')->default(0);
            $t->timestamps();
            $t->unique(['product_id', 'warehouse_id']);
        });

        Schema::create('product_batches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
            $t->string('dot_code', 4)->nullable();
            $t->unsignedTinyInteger('mfg_week')->nullable();
            $t->unsignedSmallInteger('mfg_year')->nullable();
            $t->date('mfg_date')->nullable();
            $t->integer('qty_on_hand')->default(0);
            $t->timestamps();
            $t->index(['product_id', 'warehouse_id', 'mfg_date']);
        });

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->foreignId('batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            $t->string('type'); // po_receive|invoice_deduct|return_in|adjustment|transfer_out|transfer_in
            $t->integer('qty_delta');
            $t->decimal('unit_cost', 18, 2)->default(0);
            $t->nullableMorphs('reference');
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['product_id', 'created_at']);
        });

        Schema::create('stock_transfers', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('from_warehouse_id')->constrained('warehouses');
            $t->foreignId('to_warehouse_id')->constrained('warehouses');
            $t->string('status')->default('draft'); // draft|in_transit|received|cancelled
            $t->date('transfer_date');
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('batch_id')->nullable()->constrained('product_batches')->nullOnDelete();
            $t->integer('qty');
            $t->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('country')->default('ID');
            $t->string('npwp_16', 16)->nullable();
            $t->string('nitku_22', 22)->nullable();
            $t->string('email')->nullable();
            $t->string('phone')->nullable();
            $t->text('address')->nullable();
            $t->string('currency', 3)->default('IDR');
            $t->unsignedInteger('payment_terms_days')->default(30);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('status')->default('draft'); // draft|ordered|received|cancelled
            $t->boolean('is_import')->default(false);
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->timestamp('received_at')->nullable();
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->decimal('landed_cost_total', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->integer('qty');
            $t->decimal('unit_price', 18, 2);
            $t->decimal('line_total', 18, 2)->default(0);
            $t->decimal('landed_cost_alloc', 18, 2)->default(0);
            $t->decimal('landed_unit_cost', 18, 2)->default(0);
            $t->string('dot_code', 4)->nullable();
            $t->integer('qty_received')->default(0);
            $t->timestamps();
        });

        Schema::create('po_landed_costs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->string('type'); // freight|customs_duty|port_trucking|pph22_import|other
            $t->string('description')->nullable();
            $t->decimal('amount', 18, 2);
            $t->string('allocation_method')->default('value'); // value|qty|weight
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['po_landed_costs', 'purchase_order_items', 'purchase_orders', 'suppliers', 'stock_transfer_items', 'stock_transfers', 'stock_movements', 'product_batches', 'stock_levels', 'products', 'product_categories', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
