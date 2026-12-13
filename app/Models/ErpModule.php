<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ErpModule extends Model
{
    protected $table = 'erp_modules';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_core' => 'boolean',
            'settings_json' => 'array',
        ];
    }
}
