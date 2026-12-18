<?php

namespace App\Filament\Resources\PriceLists;

use App\Models\PriceList;
use App\Models\Product;
use App\Services\CommercialFlowService;
use App\Support\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

final class PriceListActions
{
    public static function fill(): Action
    {
        return Action::make('fillFromB2b')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('products.edit'))
            ->label('Fill from B2B price')
            ->icon(Heroicon::OutlinedCalculator)
            ->modalHeading(__('Fill from B2B price minus default discount %'))
            ->modalDescription(fn (PriceList $record) => "Each active product is priced at its B2B sell price minus {$record->default_discount_pct}%.")
            ->schema([
                Select::make('brand')->placeholder(__('All brands'))
                    ->options(fn () => Product::query()->whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand', 'brand')),
                Toggle::make('overwrite')->label('Overwrite prices already on this list')->default(false),
            ])
            ->modalSubmitActionLabel(__('Fill prices'))
            ->action(function (PriceList $record, array $data) {
                $count = app(CommercialFlowService::class)->fillPriceListFromB2b($record, (bool) $data['overwrite'], $data['brand'] ?? null);
                Notification::make()->title("{$count} prices written to {$record->name}")->success()->send();
            });
    }

    public static function pdf(): Action
    {
        return Action::make('pdf')
            ->label('PDF price list')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(fn (PriceList $record) => Pdf::download(
                'pdf.price-list',
                ['priceList' => $record->load('items.product')],
                Pdf::filename($record->code, 'DaftarHarga'),
                'landscape',
            ));
    }
}
