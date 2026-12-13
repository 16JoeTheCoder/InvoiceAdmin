<?php

namespace App\Filament\Resources\VendorBills\Pages;

use App\Filament\Resources\VendorBills\VendorBillResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListVendorBills extends ListRecords
{
    protected static string $resource = VendorBillResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Record bill'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'unpaid' => Tab::make('Unpaid')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['open', 'partial'])),
            'overdue' => Tab::make('Overdue')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['open', 'partial'])->whereDate('due_date', '<', today())),
            'draft' => Tab::make('Draft')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'draft')),
            'paid' => Tab::make('Paid')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),
            'all' => Tab::make('All'),
        ];
    }
}
