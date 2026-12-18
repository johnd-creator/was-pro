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
        if ($year === now()->year) {
            $growth = FabaMovement::query()->approved()->whereBetween('transaction_date', [today()->subDays(29), today()])
                ->whereNotIn('movement_type', [FabaMovement::TYPE_ADJUSTMENT_IN, FabaMovement::TYPE_ADJUSTMENT_OUT, FabaMovement::TYPE_OPENING_BALANCE])
                ->selectRaw("material_type, SUM(CASE WHEN stock_effect='in' THEN quantity ELSE -quantity END) AS net, COUNT(DISTINCT transaction_date) AS days")
                ->groupBy('material_type')->get()->filter(fn ($row) => $row->net > 0 && $row->days >= 7)->mapWithKeys(fn ($row) => [$row->material_type => $row->net / 30])->all();
        }

        $process->setAttribute('revisions', FabaAuditLog::query()->where('year', $year)->where('module', FabaAuditLog::MODULE_APPROVAL)->whereIn('action', ['reject', 'reopen'])->count());
        $process->setAttribute('months', FabaMonthlyApproval::query()->where('year', $year)->where('status', FabaMonthlyApproval::STATUS_APPROVED)->count());

        return ['destinations' => $destinations, 'growth' => $growth, 'process' => $process->only(['approved', 'rejected', 'pending', 'hours', 'corrections', 'revisions', 'months'])];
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
                    'onTime' => $rows->filter(fn ($p) => $p->planned_date->toDateString() <= min($end, $service->actualDateLimit()) && round($p->haulings->filter(fn ($h) => $h->hauling_date <= $p->planned_date)->sum('quantity'), 2) >= (float) $p->quantity)->count()])->values();
        }

        return ['monthly' => $monthly, 'plans' => $plans, 'canPlan' => $enabled && $user->hasPermission('waste_hauling.submit') && ($user->hasPermission('waste_hauling.view_all') || $user->hasPermission('waste_hauling.view_own'))];
    }
}
