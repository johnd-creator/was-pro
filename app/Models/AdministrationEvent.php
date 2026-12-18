<?php

namespace App\Models;

use App\Services\ActivityHistory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class AdministrationEvent extends Model
{
    use HasUuids;

    protected $table = 'public.administration_events';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public static function record(Model $target, string $action, array $changes = []): void
    {
        $event = new self;
        $event->forceFill([...ActivityHistory::actor(auth()->id()), 'actor_id' => auth()->id(), 'action' => $action,
            'target_id' => $target->getKey(), 'target_name' => $target->name, 'changes' => $changes])->save();
    }

    public static function recent(): array
    {
        if (! auth()->user()?->isSuperAdmin() || ! \Illuminate\Support\Facades\Schema::hasTable('public.administration_events')) {
            return [];
        }

        return self::query()->latest()->limit(50)->get()->toArray();
    }
}
