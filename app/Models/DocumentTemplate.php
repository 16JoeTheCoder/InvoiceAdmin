<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DocumentTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'blocks_json' => 'array',
            'sheet_json' => 'array',
            'settings_json' => 'array',
            'is_default' => 'boolean',
        ];
    }

    /** Settings with defaults filled in. */
    public function setting(string $key, mixed $default = null): mixed
    {
        return data_get($this->settings_json ?? [], $key, $default);
    }

    /** The frozen copy stored on an invoice at finalise. */
    public function snapshot(): array
    {
        return $this->only(['id', 'name', 'type', 'source', 'blocks_json', 'sheet_json', 'settings_json']) + ['frozen_at' => now()->toIso8601String()];
    }
}
