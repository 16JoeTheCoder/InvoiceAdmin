<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('type'); // asset|liability|equity|revenue|expense
            $t->string('subtype')->nullable(); // cash|bank|receivable|inventory|payable|tax|cogs|...
            $t->foreignId('parent_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->boolean('is_system')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->date('entry_date')->index();
            $t->string('description');
            $t->nullableMorphs('source');
            $t->string('status')->default('posted'); // posted|reversed
            $t->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $t->decimal('total_debit', 18, 2)->default(0);
            $t->decimal('total_credit', 18, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained();
            $t->string('memo')->nullable();
            $t->decimal('debit', 18, 2)->default(0);
            $t->decimal('credit', 18, 2)->default(0);
            $t->timestamps();
            $t->index(['account_id', 'journal_entry_id']);
        });

        Schema::create('expenses', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->date('expense_date');
            $t->foreignId('account_id')->constrained(); // expense account
            $t->foreignId('paid_from_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('payee_name')->nullable();
            $t->string('description');
            $t->decimal('amount', 18, 2); // gross DPP
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->string('pph_type')->nullable(); // pph23|pph4_2
            $t->decimal('pph_rate', 5, 2)->default(0);
            $t->decimal('pph_amount', 18, 2)->default(0);
            $t->decimal('net_paid', 18, 2)->default(0);
            $t->string('receipt_path')->nullable();
            $t->boolean('is_recurring')->default(false);
            $t->string('status')->default('posted'); // draft|posted
            $t->json('custom_fields_json')->nullable();
            $t->timestamps();
        });

        Schema::create('vendor_bills', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique();
            $t->string('supplier_invoice_ref')->nullable();
            $t->foreignId('supplier_id')->constrained();
            $t->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $t->date('bill_date');
            $t->date('due_date');
            $t->decimal('subtotal', 18, 2)->default(0);
            $t->decimal('vat_amount', 18, 2)->default(0);
            $t->string('pph_type')->nullable();
            $t->decimal('pph_rate', 5, 2)->default(0);
            $t->decimal('pph_amount', 18, 2)->default(0);
            $t->decimal('grand_total', 18, 2)->default(0);
            $t->decimal('paid_amount', 18, 2)->default(0);
            $t->string('status')->default('open'); // draft|open|partial|paid|void
            $t->boolean('is_recurring')->default(false);
            $t->string('receipt_path')->nullable();
            $t->timestamps();
        });

        Schema::create('bill_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_bill_id')->constrained()->cascadeOnDelete();
            $t->date('payment_date');
            $t->decimal('amount', 18, 2);
            $t->string('method')->default('bank_transfer');
            $t->string('bank_ref')->nullable();
            $t->timestamps();
        });

        Schema::create('input_vat_records', function (Blueprint $t) {
            $t->id();
            $t->string('source_type')->default('faktur'); // faktur|pib
            $t->string('document_number');
            $t->date('document_date');
            $t->string('period', 7)->index(); // YYYY-MM masa pajak
            $t->foreignId('supplier_id')->nullable()->constrained()->nullOnDelete();
            $t->string('seller_npwp', 16)->nullable();
            $t->string('seller_name');
            $t->decimal('dpp', 18, 2);
            $t->decimal('vat_amount', 18, 2);
            $t->boolean('is_creditable')->default(true);
            $t->nullableMorphs('reference');
            $t->timestamps();
        });

        Schema::create('withholding_tax_records', function (Blueprint $t) {
            $t->id();
            $t->string('pph_type'); // pph23|pph4_2
            $t->string('tax_object_code'); // e.g. 24-104-14
            $t->string('period', 7)->index();
            $t->date('withholding_date');
            $t->string('recipient_id_type')->default('TIN'); // TIN|NIK
            $t->string('recipient_tin', 16);
            $t->string('recipient_nitku', 22)->nullable();
            $t->string('recipient_name');
            $t->decimal('dpp', 18, 2);
            $t->decimal('rate', 5, 2);
            $t->decimal('pph_amount', 18, 2);
            $t->string('document_type')->default('Invoice');
            $t->string('document_number')->nullable();
            $t->date('document_date')->nullable();
            $t->string('status')->default('draft'); // draft|exported|uploaded
            $t->string('bupot_number')->nullable();
            $t->nullableMorphs('source');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['withholding_tax_records', 'input_vat_records', 'bill_payments', 'vendor_bills', 'expenses', 'journal_lines', 'journal_entries', 'accounts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
