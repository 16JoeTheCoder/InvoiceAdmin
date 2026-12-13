<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('New invoice')];
    }

    public function getTabs(): array
    {
        $needsXml = fn (Builder $query) => $query->whereNotNull('finalized_at')
            ->where('status', '!=', 'void')
            ->whereIn('trx_code', ['04', '01'])
            ->where('nsfp_status', 'unexported');

        return [
            'all' => Tab::make('All'),
            'draft' => Tab::make('Draft')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'draft')),
            'unpaid' => Tab::make('Unpaid')->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', ['sent', 'partial'])),
            'overdue' => Tab::make('Overdue')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'overdue'))
                ->badge(fn () => Invoice::query()->where('status', 'overdue')->count() ?: null)
                ->badgeColor('danger'),
            'paid' => Tab::make('Paid')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'paid')),
            'coretax' => Tab::make('Needs Coretax XML')
                ->modifyQueryUsing($needsXml)
                ->badge(fn () => $needsXml(Invoice::query())->count() ?: null)
                ->badgeColor('warning'),
        ];
    }

    public function getTabsContentComponent(): Component
    {
        return parent::getTabsContentComponent()->extraAttributes(['data-gsap' => 'flip-grid'], merge: true);
    }
}
