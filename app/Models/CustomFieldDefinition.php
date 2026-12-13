<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomFieldDefinition extends Model
{
    protected $table = 'custom_field_definitions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'options_json' => 'array',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
