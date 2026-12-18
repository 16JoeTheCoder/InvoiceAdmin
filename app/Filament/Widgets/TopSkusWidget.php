<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Models\InvoiceItem;
use App\Models\Product;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Route;

class TopSkusWidget extends TableWidget
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('dashboard.view');
    }

    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        $sold = InvoiceItem::query()
            ->selectRaw('COALESCE(SUM(invoice_items.qty), 0)')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->whereColumn('invoice_items.product_id', 'products.id')
            ->whereNotNull('invoices.finalized_at')
            ->where('invoices.status', '!=', InvoiceStatus::Void->value)
            ->where('invoices.issue_date', '>=', now()->firstOfQuarter()->toDateString());

        return $table
            ->heading(__('Top SKUs this quarter'))
            ->query(fn (): Builder => Product::query()
                ->select('products.*')
                ->selectSub($sold, 'qty_sold')
                ->whereRaw('('.$sold->toSql().') > 0', $sold->getBindings())
                ->orderByDesc('qty_sold')
                ->limit(10))
            ->paginated(false)
            ->columns([
                TextColumn::make('sku')->label('SKU')->extraAttributes(['class' => 'kairos-code']),
                TextColumn::make('name')->label('Product')->description(fn (Product $record) => $record->tire_size)->wrap(),
                TextColumn::make('qty_sold')->label('Qty sold')->numeric(locale: 'id')->alignEnd()->extraAttributes(['class' => 'kairos-num']),
            ])
            ->emptyStateHeading(__('No sales yet this quarter'))
            ->emptyStateDescription(__('Finalized invoices appear here ranked by quantity.'))
            ->emptyStateActions([
                Action::make('createInvoice')
                    ->label('Create first invoice')
                    ->url(fn () => route('filament.admin.resources.invoices.create'))
                    ->visible(fn () => Route::has('filament.admin.resources.invoices.create')),
            ]);
    }
}
