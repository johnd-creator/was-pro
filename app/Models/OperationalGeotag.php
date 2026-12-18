<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationalGeotag extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['photo', 'actor_id'];

    protected function casts(): array
    {
        return ['area' => 'array', 'latitude' => 'float', 'longitude' => 'float', 'accuracy' => 'float', 'captured_at' => 'immutable_datetime'];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
