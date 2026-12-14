<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Support\MoneyMath;
use Illuminate\Support\Str;
use App\Services\InvoiceService;
use App\Support\InvoiceNumber;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    /**
     * The Ctrl+K palette opens this page with ?customer=, ?product=, ?qty= and ?final= so a typed command
     * lands as a ready draft form. Unknown or inactive records are ignored; nothing is saved until Create.
     */
    protected function fillForm(): void
    {
        parent::fillForm();

        $query = request()->query();
        $state = $this->form->getRawState();
        $changed = false;

        $customer = is_numeric($query['customer'] ?? null) ? Customer::query()->find((int) $query['customer']) : null;
        if ($customer) {
            $state['customer_id'] = $customer->getKey();
            $state['due_date'] = InvoiceForm::dueDate($state['issue_date'] ?? null, $customer);
            $state['sales_rep_id'] = $customer->sales_rep_id;
            $state['warehouse_id'] ??= InvoiceForm::defaultWarehouseId();
            $changed = true;
        }

        $product = is_numeric($query['product'] ?? null) ? Product::query()->where('active', true)->find((int) $query['product']) : null;
        if ($product) {
            $qty = max(1, min(9999, (int) ($query['qty'] ?? 1)));
            $items = [(string) Str::uuid() => [
                'product_id' => $product->getKey(),
                'batch_id' => null,
                'qty' => $qty,
                'unit_price' => InvoiceForm::priceFor($product, $state['customer_id'] ?? null),
                'discount_percent' => null,
                'line_discount' => null,
            ]];
            $changed = true;
        }

        $final = $query['final'] ?? null;
        if (is_string($final) && preg_match('/^\d{1,13}(\.\d{1,2})?$/', $final) && MoneyMath::gt($final, 0)) {
            $state['target_total'] = MoneyMath::round($final);
            $changed = true;
        }

        if ($changed) {
            $this->form->fill($state);
        }
        if (isset($items)) {
            // Set after fill(): the relationship repeater would otherwise rehydrate to one blank line.
            $this->data['items'] = $items;
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['status' => 'draft', 'created_by' => auth()->id()];
    }

    /** If someone saved the same number a moment earlier, take the next free one and say so. */
    protected function handleRecordCreation(array $data): Model
    {
        $requested = $data['invoice_number'];
        $record = InvoiceNumber::claim($requested, Carbon::parse($data['issue_date']), function (string $number) use ($data) {
            return DB::transaction(fn () => parent::handleRecordCreation(['invoice_number' => $number] + $data));
        });
        if ($record->invoice_number !== $requested) {
            Notification::make()->title(__('Number :a was just taken, so this invoice is :b.', ['a' => $requested, 'b' => $record->invoice_number]))->warning()->send();
        }

        return $record;
    }

    protected function afterCreate(): void
    {
        app(InvoiceService::class)->recalculate($this->getRecord());
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
