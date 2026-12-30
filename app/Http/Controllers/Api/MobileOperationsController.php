<?php

namespace App\Http\Controllers\Api;

use App\Models\WasteRecord;
use App\Services\DashboardAnalysis;
use App\Services\FabaRecapService;
use App\Services\HaulingPlans;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileOperationsController extends ApiController
{
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->organization) {
            return $this->error('Data organisasi belum siap.', 'TENANT_NOT_READY', status: 503);
        }
        $plans = app(HaulingPlans::class);
        $analysis = app(DashboardAnalysis::class);
        $today = $plans->actualDateLimit();
        $since = \Carbon\CarbonImmutable::parse($today)->subDays(29)->toDateString();
        $projections = [];
        if ($user->hasPermission('waste_records.view_all') && $user->hasPermission('waste_hauling.view_all')) {
            foreach ($analysis->b3($user, $since, $today)['logistics']['stock'] ?? [] as $stock) {
                $projections[] = ['name' => 'B3', ...$stock, 'capacity' => null];
            }
        }
        if ($user->hasPermission('faba_dashboard.view')) {
            $capacity = app(FabaRecapService::class)->getTpsCapacitySummary();
            $projections = array_merge($projections, app(\App\Services\OperationalInsights::class)->projections($capacity));
        }

        return $this->success([
            'contract_version' => 1, 'organization_id' => $user->organization_id,
            'as_of' => $today, 'timezone' => $plans->timezone(),
            'window_start' => $since, 'window_days' => 30, 'minimum_transaction_days' => 7,
            'features' => ['plans' => $plans->enabled() && ($user->hasPermission('waste_hauling.view_all') || $user->hasPermission('waste_hauling.view_own') || $user->hasPermission('waste_hauling.approve') || $user->hasPermission('waste_hauling.reject')), 'multi_batch' => $plans->enabled() && $user->hasPermission('hauling_plans.manage') && ($user->hasPermission('waste_hauling.view_all') || $user->hasPermission('waste_hauling.view_own')),
                'passport' => true, 'projections' => true],
            'handover' => app(\App\Services\PlanHandover::class)->panel($user),
            'work_queue' => app(\App\Services\DailyWorkQueue::class)->summary($user, in_array($request->query('queue'), ['waiting', 'help'], true) ? $request->query('queue') : 'revision', $request->integer('queue_page', 1), $request->has('queue') ? 20 : 5),
            'daily_plans' => $analysis->dailyPlans($user), 'projections' => $projections,
        ], meta: ['server_time' => now()->toIso8601String()]);
    }

    public function candidates(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->organization) {
            return $this->error('Data organisasi belum siap.', 'TENANT_NOT_READY', status: 503);
        }
        if (! app(HaulingPlans::class)->enabled() || ! $user->hasPermission('hauling_plans.manage')
            || (! $user->hasPermission('waste_hauling.view_all') && ! $user->hasPermission('waste_hauling.view_own'))) {
            return $this->error('Anda tidak memiliki izin membuat rencana.', 'FORBIDDEN', status: 403);
        }
        $records = WasteRecord::query()->approved()->with('wasteType')
            ->when(! $user->hasPermission('waste_hauling.view_all'), fn ($q) => $q->where('created_by', $user->id))
            ->whereRaw("waste_records.quantity >
                coalesce((select sum(h.quantity) from waste_haulings h where h.waste_record_id=waste_records.id and h.deleted_at is null and h.status in ('approved','pending_approval')),0)
                + coalesce((select sum(greatest(p.quantity-coalesce((select sum(a.quantity) from waste_haulings a where a.waste_hauling_plan_id=p.id and a.deleted_at is null and a.status in ('approved','pending_approval')),0),0)) from waste_hauling_plans p where p.waste_record_id=waste_records.id and p.deleted_at is null and p.status in ('approved','pending_approval')),0)")
            ->orderBy('expiry_date')->orderBy('id')->paginate(50);
        $service = app(HaulingPlans::class);
        $summaries = $service->summaries($records->getCollection());

        return $this->success($records->getCollection()->map(fn ($record) => [
            'id' => $record->id, 'record_number' => $record->record_number,
            'waste_type_id' => $record->waste_type_id, 'waste_type' => $record->wasteType?->name,
            'date' => $record->date?->toDateString(), 'unit' => $record->unit, 'expiry_date' => $record->expiry_date?->toDateString(),
            'available_quantity' => $summaries[$record->id]['available_quantity'],
        ])->values(), meta: ['pagination' => ['current_page' => $records->currentPage(),
            'last_page' => $records->lastPage(), 'total' => $records->total(), 'per_page' => 50]]);
    }
}
