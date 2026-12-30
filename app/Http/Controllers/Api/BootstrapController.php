<?php

namespace App\Http\Controllers\Api;

use App\Models\FabaInternalDestination;
use App\Models\FabaMonthlyApproval;
use App\Models\FabaMovement;
use App\Models\FabaPurpose;
use App\Models\Vendor;
use App\Models\WasteCategory;
use App\Models\WasteCharacteristic;
use App\Models\WasteHauling;
use App\Models\WasteRecord;
use App\Models\WasteSource;
use App\Models\WasteType;
use App\Services\FabaRecapService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BootstrapController extends ApiController
{
    public function __construct(protected FabaRecapService $fabaRecapService) {}

    public function me(Request $request): JsonResponse
    {
        $controller = app(AuthController::class);

        return $controller->me($request);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->organization) {
            return $this->error('Data organisasi belum siap. Hubungi administrator.', 'TENANT_NOT_READY', status: 503);
        }

        // AK-02: organization-wide figures only for users allowed to read them;
        // everyone else receives their own working scope instead.
        $records = WasteRecord::query()
            ->when(! $user->hasPermission('waste_records.view_all'), fn ($query) => $query->byUser($user->id));
        $haulings = WasteHauling::query()
            ->when(! $user->hasPermission('waste_hauling.view_all'), fn ($query) => $query->where('created_by', $user->id));

        $data = [
            'organization' => $user->organization ? [
                'id' => $user->organization->id,
                'name' => $user->organization->name,
                'code' => $user->organization->code,
            ] : null,
            'waste' => [
                'total_records' => (clone $records)->count(),
                'draft_records' => (clone $records)->draft()->count(),
                'pending_records' => (clone $records)->pendingApproval()->count(),
                'approved_records' => (clone $records)->approved()->count(),
                'total_transportations' => (clone $haulings)->count(),
                'pending_transportations' => (clone $haulings)->pendingApproval()->count(),
                'in_transit_transportations' => 0,
            ],
        ];

        $fabaMonths = [];
        if ($user->hasPermission('faba_dashboard.view')) {
            $year = (int) now()->year;
            $fabaYearlyRecap = $this->fabaRecapService->getYearlyRecap($year);
            $fabaMonths = $fabaYearlyRecap['months'];

            $data['faba'] = [
                'current_balance' => $this->fabaRecapService->getCurrentBalance(),
                'total_production' => $fabaYearlyRecap['totals']['total_production'],
                'total_utilization' => $fabaYearlyRecap['totals']['total_utilization'],
                'pending_approvals' => FabaMonthlyApproval::query()
                    ->where('status', FabaMonthlyApproval::STATUS_SUBMITTED)
                    ->count(),
                'pending_transaction_approvals' => FabaMovement::query()
                    ->pendingApproval()
                    ->count(),
                'negative_periods' => collect($fabaMonths)
                    ->filter(fn (array $month): bool => (bool) $month['warning_negative_balance'])
                    ->count(),
            ];
        }

        $data['plans_enabled'] = app(\App\Services\HaulingPlans::class)->enabled();
        if ($request->boolean('with_alerts')) {
            $alerts = app(\App\Services\OperationalAlerts::class)->summary($user, $user->organization, null);
            $data['alerts'] = collect($alerts['alerts'])->map(fn ($alert) => \Illuminate\Support\Arr::only($alert, ['id', 'title', 'description', 'tone', 'count']))->values();
            $data['attention'] = $alerts['summary'];
            $data['trends'] = $this->mobileTrends($user, $fabaMonths);
        }

        return $this->success($data, meta: [
            'server_time' => now()->toIso8601String(),
        ]);
    }

    private function mobileTrends(\App\Models\User $user, iterable $months): array
    {
        $today = now()->toImmutable();
        $series = [];
        if ($user->hasPermission('faba_dashboard.view')) {
            $series[] = ['name' => 'FABA', 'unit' => 'ton', 'rows' => collect($months)
                ->filter(fn ($row) => $row['month'] <= $today->month)
                ->map(fn ($row) => ['month' => sprintf('%04d-%02d', $today->year, $row['month']),
                    'incoming' => $row['total_production'], 'outgoing' => $row['total_utilization']])->values()];
        }
        if (! $user->hasPermission('waste_records.view_all') || ! $user->hasPermission('waste_hauling.view_all')) {
            return $series;
        }

        $start = $today->startOfMonth()->subMonths(5);
        $range = [$start->toDateString(), $today->toDateString()];
        $flows = [];
        foreach (['incoming' => [WasteRecord::query()->approved(), 'date'],
            'outgoing' => [WasteHauling::query()->approved()->whereHas('wasteRecord', fn ($q) => $q->approved()->whereDate('date', '<=', $range[1])), 'hauling_date']] as $key => [$query, $column]) {
            $rows = $query->whereBetween($column, $range)
                ->selectRaw("unit, to_char($column, 'YYYY-MM') as period, sum(quantity) as amount")
                ->groupBy('unit', 'period')->get();
            foreach ($rows as $row) {
                $flows[$row->unit][$row->period][$key] = (float) $row->amount;
            }
        }
        ksort($flows);
        foreach ($flows as $unit => $values) {
            $rows = [];
            for ($offset = 0; $offset < 6; $offset++) {
                $period = $start->addMonths($offset)->format('Y-m');
                $rows[] = ['month' => $period, 'incoming' => $values[$period]['incoming'] ?? 0, 'outgoing' => $values[$period]['outgoing'] ?? 0];
            }
            $series[] = ['name' => 'B3', 'unit' => (string) $unit, 'rows' => $rows];
        }

        return $series;
    }

    public function lookups(): JsonResponse
    {
        return $this->success([
            'waste_categories' => WasteCategory::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'code']),
            'waste_characteristics' => WasteCharacteristic::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'is_hazardous']),
            'waste_types' => WasteType::query()
                ->with(['category:id,name,code', 'characteristic:id,name,code'])
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'category_id', 'characteristic_id', 'storage_period_days']),
            'waste_sources' => WasteSource::available()
                ? WasteSource::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : [],
            'vendors' => Vendor::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'code', 'license_expiry_date']),
            'faba_internal_destinations' => FabaInternalDestination::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),
            'faba_purposes' => FabaPurpose::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name', 'slug']),
        ], meta: [
            'server_time' => now()->toIso8601String(),
        ]);
    }
}
