<?php

namespace App\Filament\Resources\CustomFieldDefinitions;

use App\Filament\Resources\CustomFieldDefinitions\Pages\ManageCustomFieldDefinitions;
use App\Models\CustomFieldDefinition;
use App\Services\CustomFieldRendererService;
use App\Support\NavGroup;
use App\Traits\HasModuleToggle;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

class CustomFieldDefinitionResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    use HasModuleToggle;

    protected static ?string $moduleKey = 'custom_fields';

    protected static ?string $model = CustomFieldDefinition::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|\UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Custom fields';

    protected static ?string $modelLabel = 'custom field';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('entity_type')
                    ->label('Applies to')
                    ->options(CustomFieldRendererService::ENTITY_TYPES)
                    ->required()
                    ->live(),
                Select::make('field_type')
                    ->label('Field type')
                    ->options(CustomFieldRendererService::FIELD_TYPES)
                    ->default('text')
                    ->required()
                    ->live(),
                TextInput::make('label')
                    ->required()
                    ->maxLength(80),
                TextInput::make('field_key')
                    ->label('Key')
                    ->helperText(__('snake_case, e.g. ply_rating. Stored in custom_fields_json.'))
                    ->required()
                    ->maxLength(50)
                    ->regex('/^[a-z][a-z0-9_]*$/')
                    ->validationMessages(['regex' => 'Use lowercase snake_case starting with a letter, e.g. ply_rating.'])
                    ->extraInputAttributes(['class' => 'kairos-code'])
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('entity_type', $get('entity_type'))),
                TagsInput::make('options_json')
                    ->label('Options')
                    ->helperText(__('Press Enter after each option.'))
                    ->visible(fn (Get $get) => $get('field_type') === 'select')
                    ->required(fn (Get $get) => $get('field_type') === 'select')
                    ->columnSpanFull(),
                Toggle::make('is_required')->label('Required'),
                Toggle::make('is_active')->label('Active')->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('entity_type')
            ->columns([
                TextColumn::make('entity_type')
                    ->label('Applies to')
                    ->formatStateUsing(fn (string $state) => CustomFieldRendererService::ENTITY_TYPES[$state] ?? $state)
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('label')->searchable()->sortable(),
                TextColumn::make('field_key')->label('Key')->searchable()->extraAttributes(['class' => 'kairos-code']),
                TextColumn::make('field_type')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state) => CustomFieldRendererService::FIELD_TYPES[$state] ?? $state),
                IconColumn::make('is_required')->label('Required')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->filters([
                SelectFilter::make('entity_type')->label('Applies to')->options(CustomFieldRendererService::ENTITY_TYPES),
            ])
            ->emptyStateHeading(__('No custom fields yet'))
            ->emptyStateDescription(__('Add fields such as ply rating or dealer region to products, customers, invoices or expenses.'))
            ->emptyStateActions([
                CreateAction::make()->label('Create first custom field'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCustomFieldDefinitions::route('/'),
        ];
    }
}
