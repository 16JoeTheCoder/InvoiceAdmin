<?php

namespace App\Filament\Resources\DocumentTemplates;

use App\Filament\Resources\DocumentTemplates\Pages\CreateDocumentTemplate;
use App\Filament\Resources\DocumentTemplates\Pages\EditDocumentTemplate;
use App\Filament\Resources\DocumentTemplates\Pages\ListDocumentTemplates;
use App\Filament\Resources\DocumentTemplates\Schemas\DocumentTemplateForm;
use App\Models\DocumentTemplate;
use App\Services\DocumentTemplateLibrary;
use App\Support\NavGroup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DocumentTemplateResource extends Resource
{
    use \App\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = DocumentTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::SETTINGS;

    protected static ?string $navigationLabel = 'Document templates';

    protected static ?string $modelLabel = 'document template';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 15;

    public static function form(Schema $schema): Schema
    {
        return DocumentTemplateForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function ($query) {
                app(DocumentTemplateLibrary::class)->ensureDefaults();

                return $query;
            })
            ->defaultSort('type')
            ->columns([
                TextColumn::make('name')->searchable()->weight('medium'),
                TextColumn::make('type')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'surat_jalan' ? 'Surat jalan' : 'Invoice')
                    ->icon(fn (string $state) => $state === 'surat_jalan' ? Heroicon::OutlinedTruck : Heroicon::OutlinedDocumentText),
                TextColumn::make('source')->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => match ($state) { 'xlsx' => 'From Excel', 'library' => 'Ready-made', default => 'Built here' }),
                IconColumn::make('is_default')->label('Default')->boolean()->trueIcon(Heroicon::Star)->falseIcon(Heroicon::OutlinedStar)->trueColor('warning'),
                TextColumn::make('updated_at')->label('Changed')->since()->color('gray'),
            ])
            ->recordActions([
                Action::make('preview')->label('Preview')->icon(Heroicon::OutlinedEye)
                    ->url(fn (DocumentTemplate $record) => route('kairos.templates.preview', $record))->openUrlInNewTab(),
                ActionGroup::make([
                    EditAction::make(),
                    self::makeDefaultAction(),
                    self::duplicateAction(),
                    DeleteAction::make(),
                ]),
            ]);
    }

    public static function makeDefaultAction(): Action
    {
        return Action::make('makeDefault')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('settings.manage'))->label('Use as default')->icon(Heroicon::OutlinedStar)
            ->visible(fn (DocumentTemplate $record) => ! $record->is_default)
            ->action(fn (DocumentTemplate $record) => app(DocumentTemplateLibrary::class)->makeDefault($record));
    }

    public static function duplicateAction(): Action
    {
        return Action::make('duplicate')
                ->authorize(fn (): bool => (bool) auth()->user()?->can('settings.manage'))->label('Duplicate')->icon(Heroicon::OutlinedDocumentDuplicate)
            ->action(function (DocumentTemplate $record) {
                $copy = $record->replicate();
                $copy->name = $record->name.' (copy)';
                $copy->is_default = false;
                $copy->source = $record->source === 'library' ? 'builder' : $record->source;
                $copy->save();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentTemplates::route('/'),
            'create' => CreateDocumentTemplate::route('/create'),
            'edit' => EditDocumentTemplate::route('/{record}/edit'),
        ];
    }
}
