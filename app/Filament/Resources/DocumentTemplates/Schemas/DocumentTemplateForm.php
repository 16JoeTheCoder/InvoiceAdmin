<?php

namespace App\Filament\Resources\DocumentTemplates\Schemas;

use App\Models\DocumentTemplate;
use App\Services\DocumentTemplateLibrary as Lib;
use App\Services\SheetTemplate;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class DocumentTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        $isSheet = fn (?DocumentTemplate $record) => $record?->source === 'xlsx';

        return $schema->columns(3)->components([
            Section::make('Template')->icon(Heroicon::OutlinedDocumentText)->columnSpan(2)->columns(3)->schema([
                TextInput::make('name')->required()->maxLength(100)->columnSpan(2),
                Select::make('type')->options(['invoice' => 'Invoice', 'surat_jalan' => 'Surat jalan'])->default('invoice')
                    ->required()->native(false)->live(),
                Toggle::make('is_default')->label('Default for this document type')->columnSpanFull(),
            ]),
            Section::make('Look')->icon(Heroicon::OutlinedSwatch)->columnSpan(1)->schema([
                ColorPicker::make('settings_json.accent')->label('Accent')->default('#1F4E86'),
                Select::make('settings_json.number_format')->label('Numbers')->native(false)->default('comma')
                    ->options(['comma' => '1,234,567 (Kairos)', 'dot' => '1.234.567']),
                Select::make('settings_json.currency_style')->label('Money columns')->native(false)->default('accounting')
                    ->options(['accounting' => 'Rp on the left, number on the right', 'plain' => 'Rp 1.234.567']),
                Grid::make(2)->schema([
                    TextInput::make('settings_json.font_size')->label('Font size')->numeric()->minValue(7)->maxValue(12)->step(0.5)->default(9.5)->suffix('pt'),
                    Select::make('settings_json.font')->label('Font')->native(false)->default('sans')->options(['sans' => 'Sans', 'serif' => 'Serif']),
                ]),
                Toggle::make('settings_json.decimals')->label('Show cents'),
                TextInput::make('settings_json.copy_label')->label('Copy mark')->default('COPY')->maxLength(20),
                Toggle::make('settings_json.two_up')->label('Two per A4 sheet (original + copy)')->default(true)
                    ->visible(fn (Get $get) => $get('type') === 'surat_jalan'),
                TextInput::make('settings_json.unit_label')->label('Unit label')->default('PCS')->maxLength(10)
                    ->visible(fn (Get $get) => $get('type') === 'surat_jalan'),
            ]),

            Section::make('Imported sheet')->icon(Heroicon::OutlinedTableCells)->columnSpanFull()
                ->visible($isSheet)
                ->schema([
                    Html::make(fn (?DocumentTemplate $record) => new HtmlString(
                        '<p style="color:var(--k-muted)">This layout comes from Excel: cells, merges, widths, fills and borders print as they were. To change it, edit the file and import it again.</p>'
                        .'<p style="margin-top:.5rem">Placeholders found: <code>'.e(implode(', ', $record?->sheet_json['placeholders'] ?? []) ?: 'none').'</code></p>'
                        .'<p style="margin-top:.5rem;color:var(--k-muted)">Available: <code>'.e(implode(' ', array_map(fn ($p) => '{{'.$p.'}}', SheetTemplate::PLACEHOLDERS))).'</code></p>'
                    )),
                ]),

            Section::make('Blocks')->icon(Heroicon::OutlinedSquares2x2)->columnSpanFull()
                ->description('Top to bottom, the way the page prints. Drag to reorder.')
                ->hidden($isSheet)
                ->schema([
                    Builder::make('blocks_json')->hiddenLabel()->collapsible()->blockNumbers(false)->addActionLabel('Add block')
                        ->blocks(self::blocks()),
                ]),
        ]);
    }

    /** @return list<Block> */
    public static function blocks(): array
    {
        return [
            Block::make('header')->label('Letterhead & title')->icon(Heroicon::OutlinedBuildingOffice2)->columns(3)->schema([
                TextInput::make('title')->default('INVOICE')->required(),
                TextInput::make('tagline')->placeholder(__('TIRE & VELG IMPORTER')),
                Toggle::make('show_contacts')->label('Sales email + WhatsApp')->default(true)->inline(false),
                CheckboxList::make('meta')->label('Right-hand details')->columns(5)->columnSpanFull()
                    ->options(['date' => 'Date', 'number' => 'Number', 'terms' => 'Terms', 'due_date' => 'Due date', 'trx_code' => 'Kode transaksi'])
                    ->default(['date', 'number', 'terms']),
                Toggle::make('compact')->label('Compact (surat jalan)'),
            ]),
            Block::make('parties')->label('Bill to / ship to')->icon(Heroicon::OutlinedUsers)->columns(3)->schema([
                TextInput::make('bill_label')->default('Bill To:'),
                TextInput::make('ship_label')->default('Ship To:'),
                Toggle::make('show_ship_to')->label('Ship-to column')->default(true)->inline(false),
                Toggle::make('show_tax_id')->label('Customer NPWP / NIK'),
                Toggle::make('band')->label('Grey label band'),
                Toggle::make('boxed')->label('Boxed (surat jalan)'),
            ]),
            Block::make('items')->label('Item table')->icon(Heroicon::OutlinedTableCells)->columns(3)->schema([
                CheckboxList::make('columns')->columns(5)->columnSpanFull()->required()
                    ->options(Lib::INVOICE_COLUMNS + ['remark' => 'Keterangan'])
                    ->default(['no', 'description', 'qty', 'price', 'total']),
                TextInput::make('min_rows')->label('Rows on the page (empty ones fill)')->numeric()->minValue(0)->maxValue(30)->default(0),
                Toggle::make('grid')->label('Full grid lines')->default(true)->inline(false),
                Toggle::make('total_qty')->label('Total qty row')->inline(false),
            ]),
            Block::make('totals')->label('Totals & bank')->icon(Heroicon::OutlinedCalculator)->columns(3)->schema([
                CheckboxList::make('rows')->columns(5)->columnSpanFull()
                    ->options(Lib::TOTAL_ROWS)
                    ->default(['subtotal', 'discount', 'dpp', 'other_tax_base', 'vat', 'grand_total']),
                TextInput::make('bank_title')->default('Billing Information'),
                Toggle::make('show_bank')->label('Bank account')->default(true)->inline(false),
                Toggle::make('show_terbilang')->label('Terbilang')->inline(false),
                Toggle::make('shade')->label('Shaded box')->inline(false),
            ]),
            Block::make('stamp_notes')->label('Stamp, notes & signature')->icon(Heroicon::OutlinedCheckBadge)->columns(3)->schema([
                Toggle::make('show_stamp')->label('PAID / VOID stamp')->default(true)->inline(false),
                TextInput::make('notes_title')->default('Notes:'),
                TextInput::make('signature_label')->default('Finance'),
                Textarea::make('notes')->label('Standing notes (one per line)')->rows(3)->columnSpanFull(),
            ]),
            Block::make('sj_footer')->label('Surat jalan footer')->icon(Heroicon::OutlinedTruck)->columns(2)->schema([
                Textarea::make('remarks')->label('Keterangan (one per line)')->rows(3),
                Textarea::make('footer')->label('Small print (one per line)')->rows(3),
                TextInput::make('left_sign')->default('Penerima,'),
                TextInput::make('right_sign')->default('Hormat Kami,'),
            ]),
            Block::make('text')->label('Free text')->icon(Heroicon::OutlinedBars3BottomLeft)->schema([
                Textarea::make('content')->rows(3)->helperText(__('Placeholders like {{customer.name}} or {{terbilang}} work here.')),
                Select::make('align')->options(['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'])->default('left')->native(false),
            ]),
            Block::make('spacer')->label('Space')->icon(Heroicon::OutlinedArrowsUpDown)->schema([
                TextInput::make('height')->numeric()->minValue(2)->maxValue(200)->default(12)->suffix('pt'),
            ]),
        ];
    }
}
