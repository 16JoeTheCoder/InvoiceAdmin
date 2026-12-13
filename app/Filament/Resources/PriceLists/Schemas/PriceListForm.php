<?php

namespace App\Filament\Resources\PriceLists\Schemas;

use App\Filament\Resources\PriceLists\PriceListResource;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PriceListForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make()
                ->columns(4)
                ->schema([
                    TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)
                        ->extraInputAttributes(['style' => 'font-family: var(--mono-font-family, monospace)']),
                    TextInput::make('name')->label('Tier')->required()->maxLength(100)->datalist(PriceListResource::TIERS),
                    TextInput::make('default_discount_pct')->label('Default discount from B2B')->numeric()->minValue(0)->maxValue(100)
                        ->suffix('%')->default('0')->required()->extraInputAttributes(['class' => 'kairos-num']),
                    Toggle::make('active')->default(true)->inline(false),
                ]),
        ]);
    }
}
