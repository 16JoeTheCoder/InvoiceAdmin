<?php

namespace App\Http\Controllers;

use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Supplier;
use App\Support\MoneyMath;
use App\Support\Palette\CommandParser;
use App\Support\ThemeCatalog;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Ctrl+K command palette: one JSON endpoint that answers "go to", "create", "find" and "switch" in one list.
 * Every result respects module switches and permissions, because it only offers what canAccess()/policies allow.
 */
class PaletteController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = Str::limit(trim((string) $request->query('q', '')), 120, '');
        $intent = CommandParser::parse($q);
        $results = [];

        if ($q === '') {
            return response()->json(['intent' => $intent, 'results' => [...$this->quickActions(), ...$this->navigation('')]]);
        }

        if ($intent['theme'] !== null) {
            $theme = ThemeCatalog::all()[$intent['theme']] ?? null;
            if ($theme) {
                $results[] = $this->item('switch', __('Switch theme to :name', ['name' => $theme['name']]), __($theme['blurb']), 'heroicon-o-swatch', post: ['theme' => $intent['theme']]);
            }
        }
        if ($intent['locale'] !== null) {
            $results[] = $this->item('switch', $intent['locale'] === 'id' ? 'Ganti bahasa ke Bahasa Indonesia' : 'Switch language to English', null, 'heroicon-o-language', post: ['locale' => $intent['locale']]);
        }
        if ($intent['mode'] !== null) {
            $results[] = $this->item('switch', $intent['mode'] === 'dark' ? __('Dark mode') : __('Light mode'), null, $intent['mode'] === 'dark' ? 'heroicon-o-moon' : 'heroicon-o-sun', js: $intent['mode']);
        }

        if ($intent['create'] || ($intent['entity'] === 'invoice' && ($intent['amount'] !== null || $intent['qty'] !== null || $intent['size'] !== null))) {
            $results = [...$results, ...$this->createActions($intent)];
        } elseif ($intent['amount'] !== null && $intent['entity'] === null && InvoiceResource::canCreate()) {
            $results[] = $this->item('create', __('New invoice with final price :amount', ['amount' => MoneyMath::idr($intent['amount'])]), __('The discount adjusts so the total lands exactly on this price.'), 'heroicon-o-calculator', InvoiceResource::getUrl('create', ['final' => $intent['amount']]));
        }

        $results = [...$results, ...$this->records($intent)];
        $results = [...$results, ...$this->navigation($intent['terms'] !== '' ? $intent['terms'] : mb_strtolower($q))];

        return response()->json(['intent' => $intent, 'results' => array_slice($results, 0, 30)]);
    }

    /** @return list<array<string, mixed>> */
    private function quickActions(): array
    {
        $out = [];
        if (InvoiceResource::canAccess() && InvoiceResource::canCreate()) {
            $out[] = $this->item('create', __('New invoice'), __('Try: new invoice for Budi 4x 205/55R16 final 5,9jt'), 'heroicon-o-document-plus', InvoiceResource::getUrl('create'));
        }
        if (CustomerResource::canAccess() && CustomerResource::canCreate()) {
            $out[] = $this->item('create', __('New customer'), null, 'heroicon-o-user-plus', CustomerResource::getUrl('create'));
        }
        if (InvoiceResource::canAccess()) {
            $out[] = $this->item('find', __('Overdue invoices'), __('Unpaid and past their due date'), 'heroicon-o-exclamation-triangle', null, query: 'overdue invoices');
            foreach (Invoice::query()->with('customer')->latest('id')->limit(3)->get() as $inv) {
                $out[] = $this->invoiceItem($inv, __('Recent'));
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function createActions(array $intent): array
    {
        $out = [];
        $terms = $intent['terms'];
        $entity = $intent['entity'] ?? 'invoice';

        $map = [
            'invoice' => [InvoiceResource::class, 'New invoice'], 'customer' => [CustomerResource::class, 'New customer'],
            'product' => [ProductResource::class, 'New product'], 'supplier' => [SupplierResource::class, 'New supplier'],
            'purchase_order' => [PurchaseOrderResource::class, 'New purchase order'],
        ];
        if (! isset($map[$entity])) {
            return $this->navigationFor($entity, true);
        }
        [$resource, $label] = $map[$entity];
        if (! $resource::canAccess() || ! $resource::canCreate()) {
            return [];
        }

        if ($entity !== 'invoice') {
            return [$this->item('create', __($label), $terms !== '' ? Str::title($terms) : null, 'heroicon-o-plus-circle', $resource::getUrl('create', array_filter(['name' => $terms !== '' ? Str::title($terms) : null])))];
        }

        $product = $this->productFor($intent);
        $customers = $terms !== '' ? $this->customerQuery($this->withoutProductWords($terms, $product))->limit(3)->get() : collect();
        $base = array_filter([
            'final' => $intent['amount'],
            'product' => $product?->getKey(),
            'qty' => $product ? ($intent['qty'] ?? 1) : null,
        ], fn ($v) => $v !== null);

        $describe = function (?Customer $customer) use ($product, $intent): string {
            $parts = [];
            if ($customer) {
                $parts[] = $customer->name;
            }
            if ($product) {
                $parts[] = ($intent['qty'] ?? 1).' × '.$product->sku.' '.$product->name;
            }
            if ($intent['amount'] !== null) {
                $parts[] = __('final :amount', ['amount' => MoneyMath::idr($intent['amount'])]);
            }

            return implode(' · ', $parts);
        };

        foreach ($customers as $customer) {
            $out[] = $this->item('create', __('New invoice for :name', ['name' => $customer->name]), $describe($customer), 'heroicon-o-document-plus', InvoiceResource::getUrl('create', ['customer' => $customer->getKey()] + $base));
        }
        if ($out === []) {
            $out[] = $this->item('create', __('New invoice'), $describe(null) ?: null, 'heroicon-o-document-plus', InvoiceResource::getUrl('create', $base));
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function records(array $intent): array
    {
        $terms = $intent['terms'];
        $entity = $intent['entity'];
        $out = [];

        if (InvoiceResource::canAccess() && in_array($entity, [null, 'invoice'], true) && ! $intent['create']) {
            $query = Invoice::query()->with('customer')->latest('issue_date')->latest('id');
            $filtered = false;
            if ($intent['status'] === 'overdue') {
                $query->where(fn (Builder $q) => $q->where('status', 'overdue')->orWhere(fn (Builder $q) => $q->whereIn('status', ['sent', 'partial'])->whereDate('due_date', '<', today())));
                $filtered = true;
            } elseif ($intent['status'] === 'unpaid') {
                $query->whereIn('status', ['sent', 'partial', 'overdue']);
                $filtered = true;
            } elseif ($intent['status'] === 'draft') {
                $query->where('status', 'draft');
                $filtered = true;
            }
            if ($intent['amount'] !== null) {
                $query->where('grand_total', MoneyMath::round($intent['amount']));
                $filtered = true;
            }
            if ($terms !== '') {
                $like = '%'.$this->escapeLike($terms).'%';
                $query->where(fn (Builder $q) => $q->where('invoice_number', 'like', $like)->orWhereHas('customer', fn (Builder $c) => $c->where('name', 'like', $like)->orWhere('code', 'like', $like)));
                $filtered = true;
            }
            if ($filtered || $entity === 'invoice') {
                foreach ($query->limit(self::LIMIT)->get() as $inv) {
                    $out[] = $this->invoiceItem($inv, __('Invoices'));
                }
            }
        }

        if ($terms !== '' && CustomerResource::canAccess() && in_array($entity, [null, 'customer'], true) && ! $intent['create']) {
            foreach ($this->customerQuery($terms)->limit(self::LIMIT)->get() as $c) {
                $out[] = $this->item('record', $c->name, trim(($c->code ?? '').' · '.($c->phone ?? ''), ' ·'), 'heroicon-o-user', CustomerResource::getUrl('edit', ['record' => $c]), group: __('Customers'));
            }
        }

        if (($terms !== '' || $intent['size'] !== null) && ProductResource::canAccess() && in_array($entity, [null, 'product'], true) && ! $intent['create']) {
            foreach ($this->productQuery($intent)->limit(self::LIMIT)->get() as $p) {
                $out[] = $this->item('record', $p->sku.' · '.$p->name, trim(($p->tire_size ?? '').' · '.MoneyMath::idr($p->sell_price_b2b), ' ·'), 'heroicon-o-cube', ProductResource::getUrl('view', ['record' => $p]), group: __('Products'));
            }
        }

        if ($terms !== '' && SupplierResource::canAccess() && in_array($entity, [null, 'supplier'], true) && ! $intent['create']) {
            $like = '%'.$this->escapeLike($terms).'%';
            foreach (Supplier::query()->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))->limit(self::LIMIT)->get() as $s) {
                $out[] = $this->item('record', $s->name, $s->code, 'heroicon-o-truck', SupplierResource::getUrl('view', ['record' => $s]), group: __('Suppliers'));
            }
        }

        if ($entity !== null && $terms === '' && $intent['status'] === null && ! $intent['create']) {
            $out = [...$out, ...$this->navigationFor($entity, false)];
        }

        return $out;
    }

    /** Every page and resource this person may open, filtered by label. @return list<array<string, mixed>> */
    private function navigation(string $needle): array
    {
        $needle = trim($needle);
        $out = [];
        foreach ($this->destinations() as $d) {
            if ($needle !== '' && ! $this->matches($needle, $d['haystack'])) {
                continue;
            }
            $out[] = $this->item('go', $d['label'], $d['group'], $d['icon'], $d['url'], group: __('Go to'));
        }

        return $needle === '' ? array_slice($out, 0, 12) : array_slice($out, 0, 8);
    }

    /** @return list<array<string, mixed>> */
    private function navigationFor(string $entity, bool $create): array
    {
        $words = CommandParser::ENTITIES[$entity] ?? [];
        $out = [];
        foreach ($this->destinations() as $d) {
            foreach ($words as $w) {
                if (strlen($w) > 2 && $this->matches($w, $d['haystack'])) {
                    $url = $d['url'];
                    if ($create && $d['resource'] && $d['resource']::hasPage('create') && $d['resource']::canCreate()) {
                        $out[] = $this->item('create', __('New :thing', ['thing' => Str::lower($d['label'])]), null, 'heroicon-o-plus-circle', $d['resource']::getUrl('create'));
                    } else {
                        $out[] = $this->item('go', $d['label'], $d['group'], $d['icon'], $url, group: __('Go to'));
                    }

                    continue 2;
                }
            }
        }

        return $out;
    }

    /** @return list<array{label: string, group: ?string, icon: mixed, url: string, haystack: string, resource: ?string}> */
    private function destinations(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $panel = Filament::getPanel('admin');
        $out = [];
        foreach ([...$panel->getResources(), ...$panel->getPages()] as $class) {
            try {
                if (! $class::canAccess()) {
                    continue;
                }
                $isResource = is_subclass_of($class, \Filament\Resources\Resource::class);
                $url = $isResource ? $class::getUrl('index') : $class::getUrl();
                $label = (string) $class::getNavigationLabel();
                $group = $class::getNavigationGroup();
                $icon = $class::getNavigationIcon();
                $english = (string) (new \ReflectionProperty($class, 'navigationLabel'))->getValue() ?: ($isResource ? Str::headline(class_basename($class::getModel())) : '');
            } catch (\Throwable) {
                continue;
            }
            $groupLabel = is_string($group) ? __($group) : null;
            $out[] = [
                'label' => $label,
                'group' => $groupLabel,
                'icon' => $icon,
                'url' => $url,
                'haystack' => mb_strtolower($label.' '.$english.' '.($isResource ? $class::getPluralModelLabel() : '').' '.$groupLabel),
                'resource' => $isResource ? $class : null,
            ];
        }

        return $cache = $out;
    }

    private function matches(string $needle, string $haystack): bool
    {
        foreach (preg_split('/\s+/u', $needle, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (! str_contains($haystack, $word)) {
                return false;
            }
        }

        return true;
    }

    private function productFor(array $intent): ?Product
    {
        if ($intent['size'] === null && $intent['terms'] === '') {
            return null;
        }
        if ($intent['size'] !== null) {
            return $this->productQuery($intent)->first();
        }
        // A whole word that is a SKU wins; otherwise no product (the words are probably a customer name).
        foreach (explode(' ', $intent['terms']) as $word) {
            if (strlen($word) >= 3 && ($p = Product::query()->where('active', true)->where('sku', $word)->first())) {
                return $p;
            }
        }

        return null;
    }

    private function withoutProductWords(string $terms, ?Product $product): string
    {
        return $product ? trim(str_ireplace($product->sku, '', $terms)) : $terms;
    }

    private function productQuery(array $intent): Builder
    {
        $query = Product::query()->where('active', true)->orderBy('sku');
        if ($intent['size'] !== null) {
            $query->where('tire_size', 'like', '%'.$this->escapeLike($intent['size']).'%');
        }
        if ($intent['terms'] !== '' && $intent['size'] === null) {
            $like = '%'.$this->escapeLike($intent['terms']).'%';
            $query->where(fn (Builder $q) => $q->where('sku', 'like', $like)->orWhere('name', 'like', $like)->orWhere('tire_size', 'like', $like)->orWhere('brand', 'like', $like));
        }

        return $query;
    }

    private function customerQuery(string $terms): Builder
    {
        $like = '%'.$this->escapeLike($terms).'%';

        return Customer::query()->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('code', 'like', $like))->orderBy('name');
    }

    private function invoiceItem(Invoice $inv, string $group): array
    {
        $status = $inv->status instanceof \BackedEnum ? $inv->status->value : (string) $inv->status;

        return $this->item('record', $inv->invoice_number.' · '.($inv->customer->name ?? ''), MoneyMath::idr($inv->grand_total).' · '.__(Str::headline($status)).' · '.__('Due').' '.$inv->due_date?->format('d M Y'), 'heroicon-o-document-text', InvoiceResource::getUrl('view', ['record' => $inv]), group: $group);
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /** @return array<string, mixed> */
    private function item(string $kind, string $title, ?string $subtitle, string|\BackedEnum|null $icon, ?string $url = null, ?string $group = null, ?array $post = null, ?string $js = null, ?string $query = null): array
    {
        return array_filter([
            'kind' => $kind,
            'group' => $group ?? match ($kind) {
                'create' => __('Create'),
                'switch' => __('Settings'),
                'find' => __('Find'),
                default => __('Results'),
            },
            'title' => $title,
            'subtitle' => $subtitle,
            'icon' => $icon !== null ? \Filament\Support\generate_icon_html($icon)?->toHtml() : null,
            'url' => $url,
            'post' => $post,
            'js' => $js,
            'query' => $query,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
