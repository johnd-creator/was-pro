<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GeoSetting extends Model
{
    protected $fillable = ['settings', 'actor_id'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }
}
