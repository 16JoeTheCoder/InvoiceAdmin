<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UiPreference extends Model
{
    protected $table = 'ui_preferences';

    protected $guarded = ['id'];

    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    protected function casts(): array
    {
        return [
            'navigation_labels_json' => 'array',
            'doc_numbering_patterns_json' => 'array',
        ];
    }
}
