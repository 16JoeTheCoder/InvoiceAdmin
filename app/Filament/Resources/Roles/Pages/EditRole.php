<?php

namespace App\Filament\Resources\Roles\Pages;

use App\Filament\Resources\Roles\RoleResource;
use App\Support\Permissions;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRole extends EditRecord
{
    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $held = $this->record->name === Permissions::SUPER_ADMIN ? Permissions::all() : $this->record->permissions()->pluck('name')->all();
        $data['permissions'] = array_fill_keys(array_keys(Permissions::GROUPS), []);
        foreach ($held as $name) {
            [$group, $action] = explode('.', $name, 2);
            $data['permissions'][$group][] = $action;
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        if ($record->name === Permissions::SUPER_ADMIN) {
            $record->syncPermissions(Permissions::all()); // locked: always full access

            return $record;
        }
        if (! in_array($record->name, Permissions::BUILT_IN, true) && filled($data['name'] ?? null)) {
            $record->update(['name' => trim($data['name'])]);
        }
        $record->syncPermissions(RoleResource::namesFrom($data['permissions'] ?? []));

        return $record;
    }
}
