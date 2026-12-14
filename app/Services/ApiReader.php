<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Support\MoneyMath;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only views of the business for the REST API and the MCP tools. One place, so both always agree.
 * Money is returned as decimal strings (never floats).
 */
class ApiReader
{
    public const MAX = 100;

    /** @return list<array<string, mixed>> */
    public function invoices(array $filters = []): array
    {
        $query = Invoice::query()->with('customer')->latest('issue_date')->latest('id');
        if (filled($filters['status'] ?? null)) {
            $status = (string) $filters['status'];
            $status === 'overdue'
                ? $query->where(fn (Builder $q) => $q->where('status', 'overdue')->orWhere(fn (Builder $q) => $q->whereIn('status', ['sent', 'partial'])->whereDate('due_date', '<', today())))
                : ($status === 'unpaid' ? $query->whereIn('status', ['sent', 'partial', 'overdue']) : $query->where('status', $status));
        }
        if (filled($filters['customer'] ?? null)) {
            $like = '%'.$this->like((string) $filters['customer']).'%';
            $query->whereHas('customer', fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }
        if (filled($filters['number'] ?? null)) {
            $query->where('invoice_number', 'like', '%'.$this->like((string) $filters['number']).'%');
        }
        if (filled($filters['from'] ?? null)) {
            $query->whereDate('issue_date', '>=', (string) $filters['from']);
        }
        if (filled($filters['to'] ?? null)) {
            $query->whereDate('issue_date', '<=', (string) $filters['to']);
        }

        return $query->limit($this->limit($filters))->get()->map(fn (Invoice $i) => $this->invoiceRow($i))->all();
    }

    /** @return array<string, mixed>|null */
    public function invoice(string $idOrNumber): ?array
    {
        $invoice = Invoice::query()->with(['customer', 'items.product'])
            ->where(fn (Builder $q) => ctype_digit($idOrNumber) ? $q->whereKey((int) $idOrNumber)->orWhere('invoice_number', $idOrNumber) : $q->where('invoice_number', $idOrNumber))
            ->first();
        if (! $invoice) {
            return null;
        }

        return $this->invoiceRow($invoice) + [
            'subtotal' => $invoice->subtotal,
            'discount_total' => $invoice->discount_total,
            'dpp' => $invoice->dpp_tax_base,
            'dpp_nilai_lain' => $invoice->other_tax_base,
            'ppn' => $invoice->vat_amount,
            'rounding' => $invoice->rounding_adjustment,
            'notes' => $invoice->notes,
            'lines' => $invoice->items->map(fn ($l) => [
                'sku' => $l->product?->sku,
                'description' => $l->product?->name,
                'qty' => (int) $l->qty,
                'unit_price' => $l->unit_price,
                'discount' => $l->discount,
                'line_total' => $l->line_total,
            ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function customers(array $filters = []): array
    {
        $query = Customer::query()->orderBy('name');
        if (filled($filters['q'] ?? null)) {
            $like = '%'.$this->like((string) $filters['q']).'%';
            $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }

        return $query->limit($this->limit($filters))->get()->map(fn (Customer $c) => [
            'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'type' => $c->type,
            'phone' => $c->phone, 'email' => $c->email, 'payment_terms_days' => $c->payment_terms_days, 'credit_limit' => $c->credit_limit,
        ])->all();
    }

    /** @return list<array<string, mixed>> */
    public function products(array $filters = []): array
    {
        $query = Product::query()->where('active', true)->withSum('stockLevels as on_hand', 'qty_on_hand')->orderBy('sku');
        if (filled($filters['q'] ?? null)) {
            $like = '%'.$this->like((string) $filters['q']).'%';
            $query->where(fn (Builder $q) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like)->orWhere('tire_size', 'like', $like)->orWhere('brand', 'like', $like));
        }

        return $query->limit($this->limit($filters))->get()->map(fn (Product $p) => [
            'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'brand' => $p->brand, 'tire_size' => $p->tire_size,
            'price_b2b' => $p->sell_price_b2b, 'price_b2c' => $p->sell_price_b2c, 'on_hand' => (int) ($p->on_hand ?? 0),
        ])->all();
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
        $finalized = Invoice::query()->whereNotIn('status', ['draft', 'void']);
        $open = (clone $finalized)->whereIn('status', ['sent', 'partial', 'overdue'])->get(['grand_total', 'paid_amount', 'due_date', 'status']);
        $overdue = $open->filter(fn ($i) => (is_object($i->status) ? $i->status->value : $i->status) === 'overdue' || ($i->due_date && $i->due_date->isBefore(today())));

        return [
            'as_of' => now()->toIso8601String(),
            'currency' => 'IDR',
            'sales_this_month_dpp' => MoneyMath::sum((clone $finalized)->whereBetween('issue_date', $month)->pluck('dpp_tax_base')),
            'invoices_this_month' => (clone $finalized)->whereBetween('issue_date', $month)->count(),
            'receivables_outstanding' => MoneyMath::sum($open->map(fn ($i) => MoneyMath::sub($i->grand_total, $i->paid_amount))),
            'open_invoices' => $open->count(),
            'overdue_invoices' => $overdue->count(),
            'overdue_amount' => MoneyMath::sum($overdue->map(fn ($i) => MoneyMath::sub($i->grand_total, $i->paid_amount))),
            'draft_invoices' => Invoice::query()->where('status', 'draft')->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function invoiceRow(Invoice $i): array
    {
        return [
            'id' => $i->id,
            'number' => $i->invoice_number,
            'status' => is_object($i->status) ? $i->status->value : $i->status,
            'issue_date' => $i->issue_date?->toDateString(),
            'due_date' => $i->due_date?->toDateString(),
            'customer' => $i->customer?->name,
            'grand_total' => $i->grand_total,
            'paid' => $i->paid_amount,
            'balance' => MoneyMath::sub($i->grand_total, $i->paid_amount),
        ];
    }

    private function limit(array $filters): int
    {
        return max(1, min(self::MAX, (int) ($filters['limit'] ?? 25)));
    }

    private function like(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
