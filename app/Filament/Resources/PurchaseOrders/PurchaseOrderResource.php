<?php

namespace App\Filament\Resources\PurchaseOrders;

use App\Filament\RelationManagers\ActivityLogRelationManager;
use App\Enums\PurchaseOrderStatus;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Schemas\PurchaseOrderForm;
use App\Filament\Resources\PurchaseOrders\Schemas\PurchaseOrderInfolist;
use App\Filament\Resources\PurchaseOrders\Tables\PurchaseOrdersTable;
use App\Models\PurchaseOrder;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'purchase_orders';

    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::INVENTORY;

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

    public static function form(Schema $schema): Schema
    {
        return PurchaseOrderForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PurchaseOrderInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PurchaseOrdersTable::configure($table);
    }

    public static function canEdit(Model $record): bool
    {
        return in_array($record->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Ordered], true) && parent::canEdit($record);
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return $record->status === PurchaseOrderStatus::Draft
            ? parent::getDeleteAuthorizationResponse($record)
            : Response::deny();
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->with(['supplier', 'warehouse', 'items.product', 'landedCosts']);
    }

    public static function getRelations(): array
    {
        return [ActivityLogRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
