<?php

namespace App\Filament\Resources\PriceLists\RelationManagers;

use App\Filament\Support\Money;
use App\Models\Product;
use App\Support\MoneyMath as M;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Prices';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('product_id')
                ->label('Product')
                ->relationship('product', 'name', fn ($query) => $query->where('active', true))
                ->getOptionLabelFromRecordUsing(fn (Product $p) => "{$p->sku} · {$p->name}")
                ->searchable(['sku', 'name', 'tire_size'])
                ->required()
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('price_list_id', $this->getOwnerRecord()->getKey())),
            TextInput::make('price')->numeric()->minValue(0)->required()->prefix('Rp')
                ->extraInputAttributes(['class' => 'kairos-num']),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('product'))
            ->columns([
                TextColumn::make('product.sku')->label('SKU')->searchable()->fontFamily('mono'),
                TextColumn::make('product.brand')->label('Brand')->sortable(),
                TextColumn::make('product.tire_size')->label('Size')->searchable(),
                TextColumn::make('product.name')->label('Product')->searchable()->limit(40),
                Money::column('product.sell_price_b2b', 'B2B price')->sortable(false),
                Money::column('price', 'List price'),
                TextColumn::make('discount')->label('vs B2B')->alignEnd()->extraAttributes(['class' => 'kairos-num'])
                    ->state(fn ($record) => M::isZero($record->product->sell_price_b2b) ? '—'
                        : M::round(M::div(M::mul(M::sub($record->product->sell_price_b2b, $record->price), '100'), $record->product->sell_price_b2b), 1).'%'),
            ])
            ->filters([
                SelectFilter::make('brand')
                    ->options(fn () => Product::query()->whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand', 'brand'))
                    ->query(fn ($query, array $data) => $query->when($data['value'] ?? null, fn ($q, $brand) => $q->whereHas('product', fn ($p) => $p->where('brand', $brand)))),
            ])
            ->headerActions([CreateAction::make()->label('Add price')])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])
            ->emptyStateHeading(__('No prices on this list'))
            ->emptyStateDescription(__('Use "Fill from B2B price" above, or add products one by one.'));
    }
}
