<?php

namespace App\Services;

use App\Http\Requests\GeoRequest;
use App\Models\FabaMovement;
use App\Models\GeoSetting;
use App\Models\OperationalGeotag;
use App\Models\WasteHauling;
use App\Models\WasteRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GeoService
{
    public const EVENTS = ['record', 'receipt', 'hauling', 'handover', 'production', 'utilization'];

    public function settings(): ?array
    {
        $org = app(OperationalInbox::class)->organization();
        if (! $org || ! auth()->user()?->canAccessOrganization($org->id) || ! Schema::hasTable($org->schema_name.'.geo_settings')) {
            return null;
        }

        return GeoSetting::query()->latest('id')->first()?->settings ?? ['modes' => array_fill_keys(self::EVENTS, 'optional'), 'accuracy' => 100, 'exceptions' => true, 'areas' => [], 'roles' => []];
    }

    public function config(): ?array
    {
        $settings = $this->settings();
        if (! $settings) {
            return null;
        }

        return array_intersect_key($settings, array_flip(['modes', 'accuracy', 'exceptions']));
    }

    public function parent(string $event, string $id): Model
    {
        $user = auth()->user();
        abort_unless($this->settings() && Str::isUuid($id), 404);
        if (in_array($event, ['production', 'utilization'], true)) {
            abort_unless($user->hasPermission('faba_'.$event.'.view'), 403);

            return FabaMovement::query()->whereIn('movement_type', $event === 'production' ? ['production', 'workshop', 'reject', 'disposal_pok'] : ['utilization_external', 'utilization_internal'])->findOrFail($id);
        }
        $record = in_array($event, ['record', 'receipt'], true);
        abort_unless($record || in_array($event, ['hauling', 'handover'], true), 404);
        $permission = $record ? 'waste_records' : 'waste_hauling';
        $all = $user->hasPermission($permission.'.view_all');
        abort_unless($all || $user->hasPermission($permission.'.view_own'), 403);

        return ($record ? WasteRecord::query() : WasteHauling::query())->when(! $all, fn ($q) => $q->where('created_by', $user->id))->findOrFail($id);
    }

    public function writable(Model $model, string $event): bool
    {
        $user = auth()->user();
        if (in_array($event, ['receipt', 'handover'], true)) {
            return $model->status === 'approved' && $user->hasPermission($event === 'receipt' ? 'waste_records.approve' : 'waste_hauling.approve');
        }
        $permission = match ($event) {
            'record' => 'waste_records.edit_own','hauling' => 'waste_hauling.submit',default => 'faba_'.$event.'.edit'
        };

        return $user->isSuperAdmin() || ($event === 'record' && $user->hasPermission('waste_records.edit_all') && $model->status === 'draft') || ($model->created_by === $user->id && $user->hasPermission($permission) && in_array($model->status ?? $model->approval_status, ['pending_review', 'draft', 'pending_approval', 'rejected'], true));
    }

    public function visible(OperationalGeotag $tag, array $settings): bool
    {
        $user = auth()->user();

        return $user->isSuperAdmin() || $tag->actor_id === $user->id || in_array($user->role_id, $settings['roles'], true);
    }

    public function detail(Model $model, string $event): ?array
    {
        $settings = $this->settings();
        if (! $settings) {
            return null;
        }
        $events = match ($event) {
            'record' => ['record', 'receipt'],'hauling' => ['hauling', 'handover'],default => [$event]
        };
        $write = array_values(array_filter($events, fn ($key) => $settings['modes'][$key] !== 'off' && $this->writable($model, $key)));
        $refs = [$model->id];
        if ($event === 'record') {
            $user = auth()->user();
            $all = $user->hasPermission('waste_hauling.view_all');
            if ($all || $user->hasPermission('waste_hauling.view_own')) {
                $refs = array_merge($refs, $model->haulings()->when(! $all, fn ($q) => $q->where('created_by', $user->id))->pluck('id')->all());
            }
        }
        $tags = OperationalGeotag::query()->where(function ($q) use ($model, $events, $refs): void {
            $q->where(fn ($r) => $r->where('reference_id', $model->id)->whereIn('event', $events));
            if (count($refs) > 1) {
                $q->orWhere(fn ($r) => $r->whereIn('reference_id', array_slice($refs, 1))->whereIn('event', ['hauling', 'handover']));
            }
        })->with('actor:id,name')->latest('id')->get()->map(function ($tag) use ($settings) {
            $base = $tag->only(['id', 'event', 'reference_id', 'quality', 'created_at', 'method']);
            if (! $this->visible($tag, $settings)) {
                return $base;
            }

            return $base + ['actor_name' => $tag->actor?->name, 'has_photo' => (bool) $tag->photo] + $tag->only(['latitude', 'longitude', 'accuracy', 'area', 'captured_at', 'reason']);
        });

        return ['id' => $model->id, 'write' => $write, 'tags' => $tags];
    }

    public function requireRecord(WasteRecord $record): void
    {
        if (($this->config()['modes']['record'] ?? null) === 'required' && ! OperationalGeotag::query()->where('reference_id', $record->id)->where('event', 'record')->exists()) {
            throw ValidationException::withMessages(['geotag' => 'Lengkapi lokasi pencatatan sebelum mengajukan.']);
        }
    }

    public function capture(Model $model, string $event, bool $append = false): void
    {
        $config = $this->settings();
        $mode = $config['modes'][$event] ?? 'off';
        if (! request()->hasFile('geotag.photo') && ! request()->filled('geotag') && ! $append && ($mode !== 'required' || $event === 'record')) {
            return;
        }
        if ($mode === 'off') {
            throw ValidationException::withMessages(['geotag' => 'Lokasi belum diaktifkan untuk kegiatan ini.']);
        }
        $input = app(GeoRequest::class)->validated('geotag');
        $correction = $append && OperationalGeotag::query()->where('reference_id', $model->id)->where('event', $event)->exists();
        $method = $input['method'];
        $area = null;
        $quality = 'exception';
        $lat = $lng = $accuracy = $time = null;
        if ($method === 'exception' && ! $config['exceptions']) {
            throw ValidationException::withMessages(['geotag' => 'Lokasi wajib diambil.']);
        }
        if ($method !== 'exception') {
            $lat = (float) $input['latitude'];
            $lng = (float) $input['longitude'];
            $time = CarbonImmutable::parse($input['captured_at'])->utc();
            $accuracy = $method === 'gps' ? (float) $input['accuracy'] : null;
            $quality = $method === 'manual' ? 'manual' : ($accuracy > $config['accuracy'] ? 'low' : 'good');
            foreach ($config['areas'] as $candidate) {
                if ($candidate['event'] !== $event) {
                    continue;
                }
                $a = sin(deg2rad($candidate['latitude'] - $lat) / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($candidate['latitude'])) * sin(deg2rad($candidate['longitude'] - $lng) / 2) ** 2;
                $distance = 12742000 * asin(sqrt(min(1, max(0, $a))));
                if (! $area || $distance - $candidate['radius'] < $area['distance'] - $area['radius']) {
                    $area = $candidate + ['distance' => $distance];
                }
            }
            if ($area && $area['distance'] > $area['radius']) {
                $quality = 'outside';
            }
        }
        if (($correction || $quality !== 'good') && blank($input['reason'] ?? null)) {
            throw ValidationException::withMessages(['geotag.reason' => match ($quality) {
                'outside' => 'Di luar area. Jelaskan alasannya.','low' => 'Akurasi rendah. Ambil ulang atau beri alasan.',default => 'Tuliskan alasan koreksi atau kendala lokasi.'
            }]);
        }
        $path = null;
        if ($photo = $input['photo'] ?? null) {
            $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($photo->get()) : false;
            if (! $image) {
                throw ValidationException::withMessages(['geotag.photo' => 'Foto tidak dapat diproses. Gunakan JPG atau PNG.']);
            }
            ob_start();
            $encoded = imagejpeg($image, null, 85);
            $bytes = ob_get_clean();
            $path = 'locations/'.app(OperationalInbox::class)->organization()->id.'/'.Str::uuid().'.jpg';
            abort_unless($encoded && $bytes && Storage::disk('local')->put($path, $bytes), 503);
            app(OperationalFiles::class)->track($path, 'local');
        }
        OperationalGeotag::query()->create(['event' => $event, 'reference_id' => $model->id, 'actor_id' => auth()->id(), 'method' => $method, 'latitude' => $lat, 'longitude' => $lng, 'accuracy' => $accuracy, 'captured_at' => $time, 'quality' => $quality, 'area' => $area, 'reason' => $input['reason'] ?? null, 'photo' => $path]);
    }

    public function stats(\Illuminate\Database\Eloquent\Builder $period): ?array
    {
        if (! $this->settings()) {
            return null;
        }
        $ids = $period->select('id');
        $tags = OperationalGeotag::query()->where('event', 'record')->whereIn('reference_id', $ids)
            ->whereIn('id', OperationalGeotag::query()->selectRaw('MAX(id)')->where('event', 'record')->groupBy('reference_id'))->get(['quality', 'area', 'reference_id']);
        $days = null;
        if (auth()->user()->hasPermission('waste_hauling.view_all')) {
            $first = WasteHauling::query()->approved()->whereIn('waste_record_id', $ids)->selectRaw('waste_record_id, MIN(hauling_date) as first_date')->groupBy('waste_record_id');
            $days = WasteRecord::query()->joinSub($first, 'first_actual', 'waste_records.id', '=', 'first_actual.waste_record_id')->whereColumn('first_date', '>=', 'date')->selectRaw('AVG(first_date::date - date::date) as days')->first()?->days;
        }
        $located = $tags->where('quality', '!=', 'exception');

        return ['admin' => auth()->user()->isSuperAdmin(), 'total' => $period->count(), 'located' => $located->count(), 'outside' => $tags->where('quality', 'outside')->count(), 'exceptions' => $tags->where('quality', 'exception')->count(), 'low' => $tags->where('quality', 'low')->count(), 'days' => $days === null ? null : round($days, 1),
            'areas' => $located->countBy(fn ($tag) => $tag->quality === 'outside' ? 'Di luar area' : ($tag->area['name'] ?? 'Tanpa batas area'))->sortDesc()->map(fn ($count, $name) => ['name' => $name, 'count' => $count])->values()];
    }
}
