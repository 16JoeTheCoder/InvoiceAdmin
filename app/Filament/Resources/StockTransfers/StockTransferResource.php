<?php

namespace App\Filament\Resources\StockTransfers;

use App\Contracts\StockLedgerInterface;
use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\StockTransfers\Pages\CreateStockTransfer;
use App\Filament\Resources\StockTransfers\Pages\EditStockTransfer;
use App\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Filament\Resources\StockTransfers\Pages\ViewStockTransfer;
use App\Filament\Resources\StockTransfers\Schemas\StockTransferForm;
use App\Filament\Resources\StockTransfers\Schemas\StockTransferInfolist;
use App\Filament\Resources\StockTransfers\Tables\StockTransfersTable;
use App\Models\InvoiceItem;
use App\Models\StockLevel;
use App\Models\StockTransfer;
use App\Support\NavGroup;
use App\Support\Pdf;
use App\Traits\HasModuleToggle;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

class StockTransferResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'stock_transfers';

    protected static ?string $model = StockTransfer::class;

    protected static ?string $recordTitleAttribute = 'number';

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::INVENTORY;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 50;

    public const STATUSES = [
        'draft' => ['Draft', 'gray'],
        'in_transit' => ['In transit', 'warning'],
        'received' => ['Received', 'success'],
        'cancelled' => ['Cancelled', 'danger'],
    ];

    public static function statusLabel(?string $status): string
    {
        return self::STATUSES[$status][0] ?? (string) $status;
    }

    public static function statusColor(?string $status): string
    {
        return self::STATUSES[$status][1] ?? 'gray';
    }

    /** Days of stock at the destination: on hand ÷ daily units invoiced there over the last 30 days. */
    public static function daysOfStock(int $productId, int $warehouseId): string
    {
        $onHand = (int) StockLevel::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->value('qty_on_hand');

        $sold = (int) InvoiceItem::query()
            ->where('product_id', $productId)
            ->whereHas('invoice', fn (Builder $query) => $query
                ->where('warehouse_id', $warehouseId)
                ->whereNotIn('status', ['draft', 'void'])
                ->whereDate('issue_date', '>=', now()->subDays(30)))
            ->sum('qty');

        if ($sold <= 0) {
            return '∞';
        }

        return max(0, (int) round($onHand * 30 / $sold)).' days';
    }

    /** @return array<Action> Ship, Receive, Cancel, Print slip */
    public static function lifecycleActions(): array
    {
        return [
            Action::make('ship')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('stock.edit'))
                ->label('Ship')
                ->icon(Heroicon::OutlinedTruck)
                ->color('primary')
                ->visible(fn (StockTransfer $record) => $record->status === 'draft')
                ->requiresConfirmation()
                ->modalDescription(__('Stock leaves the source warehouse now and is held in transit.'))
                ->action(fn (StockTransfer $record) => static::runStage($record, 'ship', 'Transfer shipped')),
            Action::make('receive')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('stock.edit'))
                ->label('Receive')
                ->icon(Heroicon::OutlinedInboxArrowDown)
                ->color('success')
                ->visible(fn (StockTransfer $record) => $record->status === 'in_transit')
                ->requiresConfirmation()
                ->modalDescription(__('Stock is added to the destination warehouse.'))
                ->action(function (StockTransfer $record, $livewire) {
                    if (static::runStage($record, 'receive', 'Transfer received')) {
                        $livewire->dispatch('kairos:celebrate');
                    }
                }),
            Action::make('cancel')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('stock.void'))
                ->label('Cancel')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->visible(fn (StockTransfer $record) => $record->status === 'draft')
                ->requiresConfirmation()
                ->action(function (StockTransfer $record) {
                    $record->update(['status' => 'cancelled']);
                    Notification::make()->title('Transfer cancelled')->success()->send();
                }),
            Action::make('printSlip')
                ->label('Print slip')
                ->icon(Heroicon::OutlinedPrinter)
                ->color('gray')
                ->visible(fn (StockTransfer $record) => $record->status !== 'cancelled')
                ->action(fn (StockTransfer $record) => Pdf::download(
                    'pdf.stock-transfer',
                    ['transfer' => $record->loadMissing(['fromWarehouse', 'toWarehouse', 'items.product', 'items.batch'])],
                    Pdf::filename($record->number, 'Transfer'),
                )),
        ];
    }

    /** The ledger moves the stock and stamps status + shipped_at/received_at. */
    private static function runStage(StockTransfer $record, string $stage, string $title): bool
    {
        if ($record->items()->doesntExist()) {
            Notification::make()->title('Add at least one line before shipping')->danger()->send();

            return false;
        }

        try {
            app(StockLedgerInterface::class)->transferStock($record, $stage);
        } catch (InsufficientStockException $e) {
            Notification::make()
                ->title('Not enough stock to ship')
                ->body($e->getMessage().' Reduce the quantity or pick another batch.')
                ->danger()
                ->send();

            return false;
        } catch (DomainException $e) {
            Notification::make()->title('Transfer not updated')->body($e->getMessage())->danger()->send();

            return false;
        }

        $record->refresh();

        Notification::make()->title($title)->success()->send();

        return true;
    }

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && parent::canEdit($record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return $record->status === 'draft'
            ? parent::getDeleteAuthorizationResponse($record)
            : Response::deny();
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->with(['fromWarehouse', 'toWarehouse', 'items.product', 'items.batch']);
    }

    public static function form(Schema $schema): Schema
    {
        return StockTransferForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return StockTransferInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StockTransfersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockTransfers::route('/'),
            'create' => CreateStockTransfer::route('/create'),
            'view' => ViewStockTransfer::route('/{record}'),
            'edit' => EditStockTransfer::route('/{record}/edit'),
        ];
    }
}
