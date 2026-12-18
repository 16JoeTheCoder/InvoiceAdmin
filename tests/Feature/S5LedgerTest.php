<?php

namespace Tests\Feature;

use App\Contracts\JournalEngineInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Exceptions\UnbalancedJournalException;
use App\Filament\Pages\AccountingStatementsPage;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\VendorBills\Pages\ListVendorBills;
use App\Filament\Resources\VendorBills\VendorBillResource;
use App\Models\Account;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\InputVatRecord;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PoLandedCost;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VendorBill;
use App\Models\Warehouse;
use App\Models\WithholdingTaxRecord;
use App\Services\JournalEngineService;
use App\Support\MoneyMath;
use Database\Seeders\ChartOfAccountsSeeder as Coa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class S5LedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleSeeder::class);
    }

    private function engine(): JournalEngineService
    {
        return app(JournalEngineInterface::class);
    }

    private function supplier(): Supplier
    {
        return Supplier::query()->create(['code' => 'SUP-1', 'name' => 'PT Jasa Konsultan', 'npwp_16' => '0123456789012345']);
    }

    /** Invoice, payment, import PO and credit note written straight to the DB, then auto-posted. */
    private function postSampleBusiness(): Invoice
    {
        $customer = Customer::query()->create(['code' => 'C-1', 'name' => 'Toko Ban Jaya']);
        $warehouse = Warehouse::query()->create(['code' => 'WH-1', 'name' => 'Gudang Pluit', 'is_default' => true]);
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV/2026/12/0001', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => 'sent', 'issue_date' => '2026-12-02', 'due_date' => '2027-01-01',
            'subtotal' => '10000000', 'dpp_tax_base' => '10000000', 'other_tax_base' => '9166666.67',
            'vat_amount' => '1100000', 'grand_total' => '11100000', 'cogs_total' => '7000000',
        ]);
        $payment = Payment::query()->create(['invoice_id' => $invoice->id, 'payment_date' => '2026-12-05', 'amount' => '5000000', 'method' => 'bank_transfer']);
        $po = PurchaseOrder::query()->create([
            'number' => 'PO/2026/12/0001', 'supplier_id' => $this->supplier()->id, 'warehouse_id' => $warehouse->id,
            'status' => 'received', 'is_import' => true, 'order_date' => '2026-12-01', 'received_at' => '2026-12-03 10:00:00',
            'subtotal' => '20000000', 'vat_amount' => '2200000', 'landed_cost_total' => '3500000', 'grand_total' => '25700000',
        ]);
        PoLandedCost::query()->create(['purchase_order_id' => $po->id, 'type' => 'freight', 'amount' => '3000000']);
        PoLandedCost::query()->create(['purchase_order_id' => $po->id, 'type' => 'pph22_import', 'amount' => '500000']);
        $cn = CreditNote::query()->create([
            'number' => 'CN/2026/12/0001', 'invoice_id' => $invoice->id, 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'status' => 'posted', 'issue_date' => '2026-12-10', 'subtotal' => '1000000', 'vat_amount' => '110000',
            'grand_total' => '1110000', 'cogs_total' => '700000',
        ]);

        $engine = $this->engine();
        $this->assertNotNull($engine->postFromInvoice($invoice));
        $engine->postFromPayment($payment);
        $engine->postFromPurchaseOrder($po->fresh());
        $engine->postFromCreditNote($cn);

        return $invoice;
    }

    public function test_s5_unbalanced_lines_throw(): void
    {
        $this->expectException(UnbalancedJournalException::class);
        $this->engine()->assertBalanced([['debit' => '100.00', 'credit' => null], ['debit' => null, 'credit' => '99.99']]);
    }

    public function test_s5_expense_with_pph23_posts_balanced_entry_and_withholding_record(): void
    {
        $this->engine()->ensureChart();
        $supplier = $this->supplier();
        $expense = ExpenseResource::createAndBook([
            'expense_date' => '2026-12-08',
            'account_id' => Account::query()->where('code', '6-1500')->value('id'),
            'supplier_id' => $supplier->id,
            'description' => 'Jasa konsultan pajak',
            'amount' => '1000000',
            'vat_amount' => '110000',
            'pph_type' => 'pph23',
        ]);

        $this->assertSame('20000.00', $expense->pph_amount);
        $this->assertSame('1090000.00', $expense->net_paid);

        $entry = JournalEntry::query()->with('lines.account')->where('source_type', $expense->getMorphClass())->where('source_id', $expense->id)->sole();
        $this->assertTrue(MoneyMath::eq($entry->total_debit, $entry->total_credit));
        $this->assertSame('1110000.00', $entry->total_debit);
        $byCode = $entry->lines->mapWithKeys(fn ($l) => [$l->account->code => [$l->debit, $l->credit]]);
        $this->assertSame(['0.00', '20000.00'], $byCode[Coa::UTANG_PPH23]);
        $this->assertSame(['0.00', '1090000.00'], $byCode[Coa::BANK_BCA]);
        $this->assertSame(['110000.00', '0.00'], $byCode[Coa::PPN_MASUKAN]);

        $wht = WithholdingTaxRecord::query()->sole();
        $this->assertSame(['pph23', '24-104-14', '0123456789012345', '20000.00', '2026-12'], [$wht->pph_type, $wht->tax_object_code, $wht->recipient_tin, $wht->pph_amount, $wht->period]);
        $this->assertTrue($wht->source->is($expense));
        $this->assertSame('110000.00', InputVatRecord::query()->sole()->vat_amount);
    }

    public function test_s5_manual_journal_round_trip(): void
    {
        $engine = $this->engine();
        $engine->ensureChart();
        $entry = $engine->postManual('Setoran modal', '2026-12-01', [
            ['account_id' => $engine->accountId(Coa::BANK_BCA), 'debit' => '50000000', 'credit' => null],
            ['account_id' => $engine->accountId(Coa::MODAL), 'debit' => null, 'credit' => '50000000', 'memo' => 'Modal awal'],
        ]);
        $this->assertStringStartsWith('JV/2026/12/', $entry->number);
        $this->assertSame('50000000.00', $entry->fresh()->total_credit);

        $reversal = $engine->reverseEntry($entry, 'Salah input');
        $this->assertSame('reversed', $entry->fresh()->status);
        $this->assertSame($entry->id, $reversal->reversal_of_id);
        $this->assertSame($reversal->id, $engine->reverseEntry($entry->fresh())->id, 'reversing twice returns the same mirror');

        $tb = AccountingStatementsPage::trialBalance(Carbon::parse('2026-01-01'), now()->addYear());
        foreach ($tb['rows'] as $row) {
            $this->assertSame('0.00', $row['closing_debit']);
            $this->assertSame('0.00', $row['closing_credit']);
        }

        $this->expectException(UnbalancedJournalException::class);
        $engine->postManual('Salah', '2026-12-01', [['account_id' => $engine->accountId(Coa::KAS), 'debit' => '10']]);
    }

    public function test_s5_trial_balance_debits_equal_credits_and_postings_are_idempotent(): void
    {
        $invoice = $this->postSampleBusiness();
        $first = JournalEntry::query()->where('source_type', $invoice->getMorphClass())->sole();
        $this->assertSame($first->id, $this->engine()->postFromInvoice($invoice)->id);
        $this->assertSame(4, JournalEntry::query()->count());

        $bill = VendorBillResource::createBill([
            'supplier_id' => Supplier::query()->value('id'), 'bill_date' => '2026-12-12', 'due_date' => '2027-01-12',
            'subtotal' => '2000000', 'vat_amount' => '220000', 'pph_type' => 'pph4_2', 'status' => 'open',
        ]);
        $this->assertSame('2020000.00', $bill->grand_total);
        VendorBillResource::pay($bill, '2020000', '2026-12-20');
        $this->assertSame('paid', $bill->fresh()->status);

        [$from, $to] = [Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')];
        $tb = AccountingStatementsPage::trialBalance($from, $to);
        $this->assertTrue(MoneyMath::eq($tb['totals']['debit'], $tb['totals']['credit']));
        $this->assertTrue(MoneyMath::eq($tb['totals']['closing_debit'], $tb['totals']['closing_credit']));
        $this->assertTrue(MoneyMath::gt($tb['totals']['debit'], 0));

        $bs = AccountingStatementsPage::report('balance_sheet', $from, $to);
        $this->assertNull($bs['note'], 'balance sheet balances');
        $this->assertTrue(MoneyMath::eq($bs['blocks'][0]['total'][2], $bs['grandTotal'][2]));

        $is = AccountingStatementsPage::report('income_statement', $from, $to);
        // 10,000,000 sales − 1,000,000 returns − 6,300,000 COGS − 2,000,000 rent bill
        $this->assertSame('700000.00', $is['grandTotal'][2]);

        $cf = AccountingStatementsPage::report('cash_flow', $from, $to);
        // +5,000,000 customer receipt − 2,020,000 bill payment
        $this->assertSame('2980000.00', $cf['grandTotal'][2]);

        $this->engine()->reverseForSource($invoice);
        $this->assertSame('reversed', $first->fresh()->status);
    }

    public function test_s5_financial_statement_pdf_and_xlsx(): void
    {
        $this->postSampleBusiness();
        $from = Carbon::parse('2026-12-01');
        $to = Carbon::parse('2026-12-31');

        $this->assertStringStartsWith('%PDF-', AccountingStatementsPage::statementPdf('balance_sheet', $from, $to));
        $this->assertStringStartsWith('%PDF-', AccountingStatementsPage::statementPdf('trial_balance', $from, $to));

        $path = AccountingStatementsPage::xlsx(AccountingStatementsPage::report('general_ledger', $from, $to, Account::query()->where('code', Coa::PIUTANG)->value('id')));
        $this->assertStringStartsWith('PK', file_get_contents($path));
        @unlink($path);
    }

    public function test_s5_engine_returns_null_when_module_off(): void
    {
        $registry = app(ModuleRegistryInterface::class);
        $registry->sync();
        $registry->toggle('double_entry_gl', false);

        $customer = Customer::query()->create(['code' => 'C-9', 'name' => 'Walk-in']);
        $warehouse = Warehouse::query()->create(['code' => 'WH-9', 'name' => 'Gudang']);
        $invoice = Invoice::query()->create([
            'invoice_number' => 'INV/2026/12/0009', 'customer_id' => $customer->id, 'warehouse_id' => $warehouse->id,
            'issue_date' => '2026-12-02', 'due_date' => '2027-01-01', 'dpp_tax_base' => '100', 'vat_amount' => '11', 'grand_total' => '111',
        ]);

        $this->assertNull($this->engine()->postFromInvoice($invoice));
        $this->assertSame(0, JournalEntry::query()->count());
        $this->assertSame(0, Account::query()->count());
    }

    public function test_s5_accounting_screens_render_for_finance(): void
    {
        $this->postSampleBusiness();
        $user = User::factory()->create();
        Role::findOrCreate('Finance');
        $user->assignRole('Finance');
        $this->actingAs($user);

        foreach (['accounts', 'journal-entries', 'journal-entries/create', 'expenses', 'expenses/create', 'vendor-bills', 'vendor-bills/create', 'accounting-statements-page'] as $path) {
            $this->get("/{$path}")->assertOk();
        }
        $this->get('/journal-entries/'.JournalEntry::query()->value('id'))->assertOk()->assertSee('Piutang Usaha');

        $engine = $this->engine();
        Livewire::test(CreateJournalEntry::class)
            ->fillForm([
                'entry_date' => '2026-12-31',
                'description' => 'Penyesuaian',
                'lines' => [
                    ['account_id' => $engine->accountId(Coa::BEBAN_LAIN_LAIN), 'debit' => '250000', 'credit' => '0'],
                    ['account_id' => $engine->accountId(Coa::KAS), 'debit' => '0', 'credit' => '200000'],
                ],
            ])
            ->assertSee('Out of balance')
            ->call('create')
            ->assertHasErrors(['data.lines']);

        Livewire::test(CreateExpense::class)
            ->fillForm([
                'expense_date' => '2026-12-15', 'account_id' => $engine->accountId('6-1200'), 'payee_name' => 'Pemilik ruko',
                'description' => 'Sewa gudang', 'amount' => '5000000', 'vat_amount' => '0', 'pph_type' => 'pph4_2',
            ])
            ->assertSchemaStateSet(['pph_amount' => '500000.00', 'net_paid' => '4500000.00'])
            ->call('create')
            ->assertHasNoErrors();
        $this->assertSame('28-409-01', WithholdingTaxRecord::query()->sole()->tax_object_code);

        Livewire::test(AccountingStatementsPage::class)
            ->set('data.from', '2026-12-01')->set('data.to', '2026-12-31')
            ->call('setTab', 'income_statement')->assertSee('Laba (rugi) bersih')
            ->call('setTab', 'cash_flow')->assertSee('Saldo kas & bank akhir')
            ->callAction('pdf')->assertHasNoErrors()
            ->callAction('xlsx')->assertHasNoErrors();

        $bill = VendorBillResource::createBill(['supplier_id' => Supplier::query()->value('id'), 'bill_date' => '2026-12-12', 'due_date' => '2027-01-12', 'subtotal' => '1000000', 'is_recurring' => true]);
        Livewire::test(ListVendorBills::class)
            ->callTableAction('pay', $bill, ['amount' => '400000', 'payment_date' => '2026-12-20', 'method' => 'bank_transfer'])
            ->assertHasNoTableActionErrors()
            ->callTableAction('duplicate', $bill);
        $this->assertSame('partial', $bill->fresh()->status);
        $this->assertSame(2, VendorBill::query()->count());

        app(ModuleRegistryInterface::class)->toggle('double_entry_gl', false);
        $this->get('/accounts')->assertForbidden();
    }
}
