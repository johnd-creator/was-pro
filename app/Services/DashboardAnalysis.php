<?php

namespace App\Services;

use App\Models\FabaAuditLog;
use App\Models\FabaMonthlyApproval;
use App\Models\FabaMovement;
use App\Models\User;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use Illuminate\Database\Eloquent\Builder;

class DashboardAnalysis
{
    public function dailyPlans(?User $user): array
    {
        $service = app(HaulingPlans::class);
        if (! $user || ! $service->enabled() || (! $user->hasPermission('waste_hauling.view_all') && ! $user->hasPermission('waste_hauling.view_own'))) {
            return [];
        }
        $day = $service->actualDateLimit();
        $viewAll = $user->hasPermission('waste_hauling.view_all');

        $rows = WasteHaulingPlan::query()->where('status', 'approved')->whereDate('planned_date', '<=', $day)
            ->when(! $viewAll, fn ($q) => $q->where(fn ($own) => $own->where('created_by', $user->id)->orWhereIn('id', $service->operatorPlans()->select('id'))))
            ->with(['wasteRecord.wasteType:id,name'])
            ->withSum(['haulings as pending' => fn ($q) => $q->where('status', 'pending_approval')], 'quantity')
            ->withSum(['haulings as used' => fn ($q) => $q->whereIn('status', ['approved', 'pending_approval'])], 'quantity')
            ->orderBy('planned_date')->get()->filter(fn ($plan) => $plan->schedule_decision !== 'pending' && (float) $plan->used < (float) $plan->quantity)
            ->map(fn ($plan) => ['record_number' => $plan->wasteRecord?->record_number, 'quantity' => (float) $plan->quantity, 'group_number' => $plan->group_number, 'waste_type' => $plan->wasteRecord?->wasteType?->name, 'source' => $viewAll || $plan->wasteRecord?->created_by === $user->id ? $plan->wasteRecord?->source : null, 'pending' => (float) $plan->pending, 'approved' => round((float) $plan->used - (float) $plan->pending, 2), 'id' => $plan->id, 'waste_record_id' => $plan->waste_record_id, 'date' => $plan->planned_date->toDateString(), 'late' => $plan->planned_date->toDateString() < $day, 'balance' => round((float) $plan->quantity - (float) $plan->used, 2), 'unit' => $plan->unit])->values()->all();
        $states = app(PlanHandover::class)->states($user, array_column($rows, 'id'));

        return array_map(fn ($row) => [...$row, 'claim' => $states[$row['id']] ?? null], $rows);
    }

    private function logistics(Builder $records, string $start, string $end, bool $enabled): array
    {
        $ids = (clone $records)->select('id');
        $trips = \App\Models\WasteHauling::query()->approved()->whereIn('waste_record_id', $ids)->whereBetween('hauling_date', [$start, $end]);
        $vendors = (clone $trips)->selectRaw('vendor_id,unit,count(*) as trips,sum(quantity) as volume')->with('vendor:id,name')->groupBy('vendor_id', 'unit')->get()->map(fn ($v) => ['name' => $v->vendor?->name ?? 'Tanpa vendor', 'unit' => $v->unit, 'trips' => (int) $v->trips, 'volume' => (float) $v->volume]);
        $sources = (clone $records)->whereBetween('date', [$start, $end])->selectRaw('source,unit,sum(quantity) as volume')->groupBy('source', 'unit')->orderByDesc('volume')->limit(8)->get()->map(fn ($v) => ['name' => $v->source ?: 'Tidak tercatat', 'unit' => $v->unit, 'volume' => (float) $v->volume]);
        $limit = app(HaulingPlans::class)->actualDateLimit();
        $since = \Carbon\CarbonImmutable::parse($limit)->subDays(29)->toDateString();
        $incoming = (clone $records)->whereDate('date', '<=', $limit)->selectRaw('unit,sum(quantity) as total,sum(quantity) filter(where date>=?) as recent,count(distinct date) filter(where date>=?) as days', [$since, $since])->groupBy('unit')->get();
        $out = \App\Models\WasteHauling::query()->approved()->whereIn('waste_record_id', $ids)->whereDate('hauling_date', '<=', $limit)->selectRaw('unit,sum(quantity) as total,sum(quantity) filter(where hauling_date>=?) as recent', [$since])->groupBy('unit')->get()->keyBy('unit');
        $stock = $incoming->map(function ($r) use ($out): array {
            $sent = $out->get($r->unit);

            return ['unit' => $r->unit, 'balance' => round($r->total - ($sent?->total ?? 0), 2), 'rate' => $r->days >= 7 ? ($r->recent - ($sent?->recent ?? 0)) / 30 : null, 'days' => (int) $r->days];
        });

        return compact('vendors', 'sources', 'stock');
    }

    public function faba(int $year): array
    {
        $base = FabaMovement::query()->where('period_year', $year)->whereDate('transaction_date', '<=', today());
        $destinations = (clone $base)->approved()->whereIn('movement_type', [FabaMovement::TYPE_UTILIZATION_EXTERNAL, FabaMovement::TYPE_UTILIZATION_INTERNAL])
            ->selectRaw('material_type, vendor_id, internal_destination_id, SUM(quantity) as volume')
            ->groupBy('material_type', 'vendor_id', 'internal_destination_id')
            ->with(['vendor:id,name', 'internalDestination:id,name'])->orderByDesc('volume')->get()
            ->map(fn ($row) => ['material' => $row->material_type, 'name' => $row->vendor?->name ?? $row->internalDestination?->name ?? 'Tanpa tujuan', 'volume' => (float) $row->volume]);
        $process = (clone $base)->selectRaw("COUNT(*) FILTER (WHERE approval_status='approved') AS approved,
            COUNT(*) FILTER (WHERE approval_status='rejected') AS rejected,
            COUNT(*) FILTER (WHERE approval_status='pending_approval') AS pending,
            COUNT(*) FILTER (WHERE movement_type IN ('adjustment_in','adjustment_out') AND approval_status='approved') AS corrections,
            AVG(EXTRACT(EPOCH FROM (approved_at - submitted_at))/3600) FILTER (WHERE approval_status='approved' AND approved_at >= submitted_at) AS hours")->first();
        $growth = [];
        if ($year === (int) substr(app(HaulingPlans::class)->actualDateLimit(), 0, 4)) {
            $rates = app(OperationalInsights::class)->activity(app(HaulingPlans::class)->actualDateLimit())->filter(fn ($row) => $row->days >= 7)->map(fn ($row) => $row->net / 30)->all();
        }

        $growth = array_filter($rates ?? [], fn ($v) => $v > 0);
        $process->setAttribute('revisions', FabaAuditLog::query()->where('year', $year)->where('module', FabaAuditLog::MODULE_APPROVAL)->whereIn('action', ['reject', 'reopen'])->count());
        $process->setAttribute('months', FabaMonthlyApproval::query()->where('year', $year)->where('status', FabaMonthlyApproval::STATUS_APPROVED)->count());

        return ['rates' => $rates ?? [], 'destinations' => $destinations, 'growth' => $growth, 'process' => $process->only(['approved', 'rejected', 'pending', 'hours', 'corrections', 'revisions', 'months'])];
    }

    public function b3(User $user, string $start, string $end): array
    {
        $service = app(HaulingPlans::class);
        $enabled = $service->enabled();
        $records = WasteRecord::query()->approved()->when(! $user->hasPermission('waste_records.view_all'), fn (Builder $q) => $q->byUser($user->id));
        $monthly = (clone $records)->whereBetween('date', [$start, $end])->with('wasteType:id,name')
            ->selectRaw("to_char(date,'YYYY-MM') AS period,waste_type_id,unit,SUM(quantity) AS total")
            ->groupByRaw("to_char(date,'YYYY-MM'),waste_type_id,unit")->orderBy('period')->get()
            ->map(fn ($row) => ['period' => $row->period, 'type' => $row->wasteType?->name, 'unit' => $row->unit, 'total' => (float) $row->total]);
        $plans = [];
        if ($enabled && ($user->hasPermission('waste_hauling.view_all') || $user->hasPermission('waste_hauling.view_own'))) {
            $plans = WasteHaulingPlan::query()->whereBetween('planned_date', [$start, $end])->whereIn('status', ['approved', 'closed'])
                ->when(! $user->hasPermission('waste_hauling.view_all'), fn ($q) => $q->where('created_by', $user->id))
                ->with(['haulings' => fn ($q) => $q->approved()->whereDate('hauling_date', '<=', $end)])->get()->groupBy('unit')
                ->map(fn ($rows, $unit) => ['unit' => $unit, 'planned' => round($rows->sum('quantity'), 2),
                    'actual' => round($rows->flatMap->haulings->sum('quantity'), 2),
                    'due' => $rows->filter(fn ($p) => $p->planned_date->toDateString() <= min($end, $service->actualDateLimit()))->count(),
                    'onTime' => $rows->filter(fn ($p) => $p->planned_date->toDateString() <= min($end, $service->actualDateLimit()) && app(OperationalInsights::class)->onTime($p))->count()])->values();
        }

        return ['logistics' => $user->hasPermission('waste_hauling.view_all') ? $this->logistics($records, $start, $end, $enabled) : null, 'monthly' => $monthly, 'plans' => $plans, 'canPlan' => $enabled && $user->hasPermission('hauling_plans.manage') && ($user->hasPermission('waste_hauling.view_all') || $user->hasPermission('waste_hauling.view_own'))];
    }
}
