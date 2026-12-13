<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $table = 'company_settings';

    protected $guarded = ['id'];

    public static function current(): self
    {
        return static::query()->firstOrCreate([], ['name' => 'PT Kairos Sukses Sejahtera']);
    }
}
