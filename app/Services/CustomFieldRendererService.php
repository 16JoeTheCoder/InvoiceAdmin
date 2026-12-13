<?php

namespace App\Services;

use App\Contracts\CustomFieldRendererInterface;
use App\Contracts\ModuleRegistryInterface;
use App\Models\CustomFieldDefinition;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Collection;

class CustomFieldRendererService implements CustomFieldRendererInterface
{
    public const ENTITY_TYPES = [
        'product' => 'Product',
        'customer' => 'Customer',
        'invoice' => 'Invoice',
        'expense' => 'Expense',
    ];

    public const FIELD_TYPES = [
        'text' => 'Text',
        'number' => 'Number',
        'date' => 'Date',
        'select' => 'Select',
        'toggle' => 'Toggle',
    ];

    /** @var array<string, Collection<int, CustomFieldDefinition>> */
    protected array $memo = [];

    public function getFormComponentsForEntity(string $entityType): array
    {
        $fields = $this->definitions($entityType)->map(fn (CustomFieldDefinition $d) => $this->field($d))->all();

        return $fields === [] ? [] : [Section::make('Custom fields')->columns(2)->schema($fields)];
    }

    public function getTableColumnsForEntity(string $entityType): array
    {
        return $this->definitions($entityType)->map(function (CustomFieldDefinition $d) {
            $name = 'custom_fields_json.'.$d->field_key;
            $column = $d->field_type === 'toggle'
                ? IconColumn::make($name)->boolean()
                : TextColumn::make($name);
            if ($d->field_type === 'number') {
                $column->numeric()->alignEnd()->extraAttributes(['class' => 'kairos-num']);
            }
            if ($d->field_type === 'date') {
                $column->date();
            }

            return $column->label($d->label)->toggleable(isToggledHiddenByDefault: true);
        })->all();
    }

    /** @return Collection<int, CustomFieldDefinition> */
    protected function definitions(string $entityType): Collection
    {
        if (! app(ModuleRegistryInterface::class)->isEnabled('custom_fields')) {
            return collect();
        }

        return $this->memo[$entityType] ??= CustomFieldDefinition::query()
            ->where('entity_type', $entityType)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    protected function field(CustomFieldDefinition $d): Field
    {
        $name = 'custom_fields_json.'.$d->field_key;
        $field = match ($d->field_type) {
            'number' => TextInput::make($name)->numeric()->extraInputAttributes(['class' => 'kairos-num']),
            'date' => DatePicker::make($name),
            'select' => Select::make($name)->options($this->options($d)),
            'toggle' => Toggle::make($name),
            default => TextInput::make($name)->maxLength(255),
        };

        return $field->label($d->label)->required($d->is_required && $d->field_type !== 'toggle');
    }

    /** @return array<string, string> */
    protected function options(CustomFieldDefinition $d): array
    {
        $options = [];
        foreach ((array) ($d->options_json ?? []) as $key => $value) {
            $value = (string) $value;
            $options[is_int($key) ? $value : (string) $key] = $value;
        }

        return $options;
    }
}
