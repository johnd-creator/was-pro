<?php

namespace App\Services;

use App\Models\FabaMovement;
use App\Models\OperationalAuditLog;
use App\Models\User;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class OperationalInsights
{
    public function onTime(WasteHaulingPlan $plan): bool
    {
        return round($plan->haulings->where('status', 'approved')->filter(fn ($h) => $h->hauling_date <= $plan->planned_date)->sum('quantity'), 2) >= (float) $plan->quantity;
    }

    public function plans(array $filters): Collection
    {
        $service = app(HaulingPlans::class);
        if (! $service->enabled()) {
            return collect();
        }
        $today = $service->actualDateLimit();

        return WasteHaulingPlan::whereBetween('planned_date', [$filters['from'], min($today, $filters['to'])])
            ->whereIn('status', ['approved', 'closed'])
            ->when($filters['unit'] !== null, fn ($q) => $q->where('unit', $filters['unit']))
            ->with(['wasteRecord:id,record_number', 'haulings' => fn ($q) => $q->whereIn('status', ['approved', 'pending_approval'])])
            ->orderBy('planned_date')->orderBy('id')->get()->map(function (WasteHaulingPlan $plan) use ($today): array {
                $approved = $plan->haulings->where('status', 'approved');
                $pending = round($plan->haulings->where('status', 'pending_approval')->sum('quantity'), 2);
                $remaining = round($plan->quantity - $approved->sum('quantity') - $pending, 2);
                $date = $plan->planned_date->toDateString();

                return ['id' => $plan->id, 'number' => $plan->wasteRecord?->record_number, 'date' => $date, 'unit' => $plan->unit,
                    'quantity' => (float) $plan->quantity, 'approved' => round($approved->sum('quantity'), 2), 'pending' => $pending, 'remaining' => $remaining,
                    'last' => $approved->max('hauling_date')?->toDateString(), 'closed' => $plan->status === 'closed',
                    'late' => $date < $today && $remaining > 0 && $plan->canBeClosed(), 'onTime' => $this->onTime($plan)];
            });
    }

    public function report(array $filters, User $user, bool $export): array
    {
        $today = app(HaulingPlans::class)->actualDateLimit();
        $filters += ['from' => CarbonImmutable::parse($today)->subDays(29)->toDateString(), 'to' => $today, 'unit' => null, 'late' => false, 'page' => 1];
        $all = $this->plans($filters);
        $late = $all->where('late', true);
        $rows = ($filters['late'] ? $late : $all)->values();
        if ($export) {
            return $rows->all();
        }
        $due = $all->count();
        $onTime = $all->where('onTime', true)->count();
        $pages = max(1, (int) ceil($rows->count() / 25));
        $filters['page'] = min((int) $filters['page'], $pages);
        $filters['late'] = (bool) $filters['late'];
        $records = WasteRecord::query()->when($filters['unit'] !== null, fn ($q) => $q->where('unit', $filters['unit']));
        $pendingQuery = (clone $records)->where('status', 'pending_review')->whereBetween('submitted_at', [$filters['from'], CarbonImmutable::parse($filters['to'])->endOfDay()])
            ->orderBy('submitted_at')->orderBy('id');
        $asOf = now();
        $ages = (clone $pendingQuery)->pluck('submitted_at')->map(fn ($date) => max(0, (int) $date->diffInHours($asOf)));
        $pending = $pendingQuery->limit(10)->get(['id', 'record_number', 'submitted_at'])->map(fn ($r) => ['id' => $r->id, 'number' => $r->record_number, 'hours' => max(0, (int) $r->submitted_at->diffInHours($asOf))]);
        $rejections = OperationalAuditLog::where('module', 'waste_records')->where('details->after->status', 'rejected')
            ->where('details->before->status', 'pending_review')->whereIn('reference_id', $records->select('id'))
            ->whereBetween('created_at', [$filters['from'], CarbonImmutable::parse($filters['to'])->endOfDay()])->latest();
        $totals = (clone $rejections)->reorder()->selectRaw('count(*) as decisions,count(distinct reference_id) as transactions')->first();
        $rejections = $rejections->limit(10)->get(['reference_id', 'details', 'created_at']);

        return ['filters' => $filters, 'due' => $due, 'onTime' => $onTime, 'late' => $late->count(), 'percent' => $due ? round($onTime * 100 / $due, 1) : null,
            'rows' => $rows->forPage($filters['page'], 25)->values(), 'pages' => $pages, 'canExport' => $user->hasPermission('b3_reports.export'),
            'pending' => ['count' => $ages->count(), 'median' => $ages->median(), 'oldest' => $ages->max(), 'items' => $pending],
            'returns' => ['count' => (int) $totals->decisions, 'unique' => (int) $totals->transactions,
                'items' => $rejections->map(fn ($log) => ['id' => $log->reference_id, 'number' => $log->details['after']['record_number'] ?? 'Catatan B3', 'reason' => $log->details['after']['rejection_reason'] ?? null])]];
    }

    public function activity(string $day): Collection
    {
        $since = CarbonImmutable::parse($day)->subDays(29)->toDateString();

        return FabaMovement::query()->approved()->whereBetween('transaction_date', [$since, $day])
            ->whereNotIn('movement_type', [FabaMovement::TYPE_ADJUSTMENT_IN, FabaMovement::TYPE_ADJUSTMENT_OUT, FabaMovement::TYPE_OPENING_BALANCE])
            ->selectRaw("material_type,SUM(CASE WHEN stock_effect='in' THEN quantity ELSE -quantity END) AS net,COUNT(DISTINCT transaction_date) AS days,MAX(updated_at) AS last_update")
            ->groupBy('material_type')->get()->keyBy('material_type');
    }

    public function forecast(float $balance, float $capacity, float $net, int $days, bool $current = true): array
    {
        $rate = $current && $days >= 7 ? $net / 30 : null;
        $state = match (true) {
            $capacity <= 0 => 'Kapasitas belum diatur',
            $balance < 0 => 'Periksa saldo negatif',
            $balance > $capacity => 'Melebihi kapasitas',
            $balance === $capacity => 'Kapasitas tercapai',
            ! $current => 'Saldo di luar periode berjalan',
            $rate === null => 'Data belum cukup',
            $rate <= 0 => 'Stok tidak meningkat',
            default => 'Estimasi menuju penuh',
        };

        return ['message' => $state, 'active_days' => $days, 'rate' => $rate, 'active_rate' => $days > 0 ? $net / $days : null,
            'days' => $state === 'Estimasi menuju penuh' ? (int) ceil(($capacity - $balance) / $rate) : null,
            'excess' => $capacity > 0 ? max(0, round($balance - $capacity, 2)) : null, 'remaining' => $capacity > 0 ? max(0, round($capacity - max(0, $balance), 2)) : null];
    }

    public function projections(array $capacity): array
    {
        $today = app(HaulingPlans::class)->actualDateLimit();
        $activity = $this->activity($today);
        $period = $capacity['period'];
        $current = sprintf('%04d-%02d', $period['year'], $period['month']) === substr($today, 0, 7);

        return array_map(function (array $item) use ($activity, $period, $current, $today): array {
            $row = $activity->get($item['material_type']);

            return ['name' => $item['material_type'], 'unit' => 'ton', 'balance_period' => $period, 'balance' => $item['balance'], 'capacity' => $item['capacity'],
                'as_of' => $today, 'from' => CarbonImmutable::parse($today)->subDays(29)->toDateString(), 'last_update' => $row?->last_update,
                ...$this->forecast($item['balance'], $item['capacity'], $row?->net ?? 0, $row?->days ?? 0, $current)];
        }, $capacity['materials']);
    }
}
