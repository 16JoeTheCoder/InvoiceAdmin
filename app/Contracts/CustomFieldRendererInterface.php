<?php

namespace App\Contracts;

use Filament\Schemas\Components\Component;
use Filament\Tables\Columns\Column;

interface CustomFieldRendererInterface
{
    /**
     * Form fields bound to `custom_fields_json.{field_key}` for an entity
     * ('product' | 'customer' | 'invoice' | 'expense'). Empty when the custom_fields module is off.
     *
     * @return array<int, Component|\Filament\Forms\Components\Field>
     */
    public function getFormComponentsForEntity(string $entityType): array;

    /** @return array<int, Column> toggleable, hidden by default */
    public function getTableColumnsForEntity(string $entityType): array;
}
