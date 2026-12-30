<?php

namespace App\Http\Controllers\WasteManagement;

use App\Exceptions\OperationalConflict;
use App\Http\Controllers\Controller;
use App\Http\Requests\WasteManagement\ApproveWasteHaulingRequest;
use App\Http\Requests\WasteManagement\CloseWasteHaulingPlanRequest;
use App\Http\Requests\WasteManagement\RejectWasteHaulingRequest;
use App\Http\Requests\WasteManagement\WasteHaulingPlanRequest;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use App\Services\ApprovalSeparation;
use App\Services\HaulingPlans;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WasteHaulingPlansController extends Controller
{
    private function outcome(bool $success, string $message): RedirectResponse|JsonResponse
    {
        if (request()->is('api/*')) {
            return response()->json(['success' => $success, 'message' => $message, 'data' => null, 'meta' => (object) [], ...($success ? [] : ['error_code' => 'CONFLICT', 'errors' => (object) []])], $success ? 200 : 409);
        }

        return back()->with($success ? 'success' : 'error', $message);
    }

    private function enabled(): void
    {
        abort_unless(app(HaulingPlans::class)->enabled(), 404);
    }

    private function all(): bool
    {
        return auth()->user()->hasPermission('waste_hauling.view_all');
    }

    private function reviewer(): bool
    {
        return auth()->user()->hasPermission('waste_hauling.approve') || auth()->user()->hasPermission('waste_hauling.reject');
    }

    public function index(\App\Http\Requests\WasteManagement\MobilePlanCalendarRequest $request): Response|JsonResponse
    {
        $this->enabled();
        $service = app(HaulingPlans::class);
        $can = $this->planPermissionCheck();
        $viewAll = $can('view_all');
        $plans = WasteHaulingPlan::query()->with(['wasteRecord.wasteType:id,name', 'createdBy', 'approvedByUser', 'closedByUser', 'haulings'])
            ->when(! $viewAll && ! $can('approve') && ! $can('reject'), fn ($q) => $q->where(fn ($own) => $own->where('created_by', auth()->id())->orWhereIn('id', $service->operatorPlans()->select('id'))))->latest()->orderByDesc('id');
        if ($request->filled('from')) {
            $plans->whereDate('planned_date', '>=', $request->validated('from'));
        }
        if ($request->filled('to')) {
            $plans->whereDate('planned_date', '<=', $request->validated('to'));
        }
        if ($request->filled('status')) {
            $plans->where('status', $request->validated('status'));
        }
        if (request()->is('api/*')) {
            $page = $plans->paginate(30);
            $claims = $this->claims($page->getCollection());

            return response()->json(['success' => true, 'message' => null, 'data' => $page->getCollection()->map(fn ($plan) => $this->serialize($plan, can: $can, claims: $claims)),
                'meta' => ['pagination' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()]]]);
        }
        $plans = $plans->get();
        $claims = $this->claims($plans);
        $operatorIds = $viewAll || $plans->isEmpty()
            ? []
            : $service->operatorPlans()->pluck('id')->flip()->all();
        $records = WasteRecord::query()->with('wasteType')
            ->withSum('approvedHaulings as approved_hauled_quantity', 'quantity')
            ->approved()->when(! $viewAll, fn ($q) => $q->where('created_by', auth()->id()))
            ->orderBy('date')->get();
        $summaries = $service->summaries($records);

        return Inertia::render('waste-management/hauling-plans/Index', ['scheduleEnabled' => \Illuminate\Support\Facades\Schema::hasColumn('waste_hauling_plans', 'requested_date'), 'canCreatePlan' => $can('manage'), 'plansEnabled' => true, 'today' => $service->actualDateLimit(),
            'plans' => $plans->map(fn (WasteHaulingPlan $plan): array => $this->serialize(
                $plan,
                $viewAll || $plan->created_by === auth()->id() || isset($operatorIds[$plan->id]),
                $can,
                $claims,
            )),
            'records' => $records->map(fn (WasteRecord $record): array => $this->record($record, $summaries[$record->id]['available_quantity'], $viewAll)),
        ]);
    }

    public function store(WasteHaulingPlanRequest $request): RedirectResponse|JsonResponse
    {
        $this->enabled();
        $data = $request->validated();
        $multiple = isset($data['items']);
        $items = $data['items'] ?? [['waste_record_id' => $data['waste_record_id'], 'quantity' => $data['quantity']]];
        $records = collect($items)->map(function (array $item): WasteRecord {
            $record = WasteRecord::query()->findOrFail($item['waste_record_id']);
            abort_unless($this->all() || $record->created_by === auth()->id(), 403);

            return $record;
        });
        if ($multiple && $records->pluck('waste_type_id')->unique()->count() !== 1) {
            throw ValidationException::withMessages(['items' => 'Pilih batch dari satu jenis limbah yang sama.']);
        }

        $group = \Illuminate\Support\Facades\Schema::hasColumn('waste_hauling_plans', 'group_number')
            ? ['group_number' => 'RP-'.str_replace('-', '', $data['planned_date']).'-'.strtoupper(bin2hex(random_bytes(6)))] : [];
        $plans = [];
        foreach ($items as $index => $item) {
            try {
                $plans[] = WasteHaulingPlan::query()->create([
                    ...$group,
                    'waste_record_id' => $records[$index]->id,
                    'quantity' => $item['quantity'],
                    'unit' => $records[$index]->unit,
                    'planned_date' => $data['planned_date'],
                    'notes' => $data['notes'] ?? null,
                    'status' => 'pending_approval',
                    'created_by' => auth()->id(),
                    'submitted_by' => auth()->id(),
                    'submitted_at' => now(),
                ]);
            } catch (OperationalConflict $exception) {
                if (! $multiple) {
                    throw $exception;
                }

                throw ValidationException::withMessages(["items.$index.quantity" => $exception->getMessage()]);
            }
        }

        if ($request->is('api/*')) {
            return response()->json(['success' => true, 'message' => null, 'meta' => (object) [], 'data' => collect($plans)->map->only(['id', 'status'])], 201);
        }

        if ($request->boolean('calendar')) {
            return redirect()->route('waste-management.hauling-plans.index')->with('success', count($plans).' rencana diajukan. Menunggu persetujuan.');
        }

        return count($plans) === 1
            ? redirect()->route('waste-management.hauling-plans.show', $plans[0])->with('success', 'Rencana diajukan. Saldo limbah belum berkurang.')
            : redirect()->route('waste-management.hauling-plans.index')->with('success', count($plans).' rencana diajukan. Persetujuan dan realisasi tetap per catatan. Saldo limbah belum berkurang.');
    }

    public function show(string $wasteHaulingPlan): Response|JsonResponse
    {
        $this->enabled();
        $plan = WasteHaulingPlan::query()->findOrFail($wasteHaulingPlan);
        abort_unless($this->all() || $this->reviewer() || $plan->created_by === auth()->id() || app(HaulingPlans::class)->canOperatePlan($plan->id), 403);

        if (request()->is('api/*')) {
            $data = $this->serialize($plan);
            $data['reschedule_reason'] = $plan->reschedule_reason;
            $data['schedule_note'] = $plan->schedule_note;
            $data['schedule_request_id'] = $plan->schedule_request_id;

            return response()->json(['success' => true, 'message' => null, 'meta' => (object) [], 'data' => $data]);
        }

        return Inertia::render('waste-management/hauling-plans/Show', ['activity' => fn () => app(\App\Services\ActivityHistory::class)->operational('waste_hauling_plans', $wasteHaulingPlan), 'scheduleEnabled' => \Illuminate\Support\Facades\Schema::hasColumn('waste_hauling_plans', 'requested_date'),
            'handover' => $plan->canBeClosed() && $plan->planned_date->toDateString() <= app(HaulingPlans::class)->actualDateLimit() ? app(\App\Services\PlanHandover::class)->panel(auth()->user()) : null,
            'scheduleInfo' => $plan->only(['schedule_request_id', 'reschedule_reason', 'schedule_note']),
            'plan' => $this->serialize($plan), 'record' => $this->record($plan->wasteRecord)]);
    }

    public function schedule(\App\Http\Requests\WasteManagement\HaulingScheduleRequest $request, string $wasteHaulingPlan): RedirectResponse|JsonResponse
    {
        $this->enabled();
        abort_unless(\Illuminate\Support\Facades\Schema::hasColumn('waste_hauling_plans', 'requested_date'), 404);

        return app(\App\Services\OperationalTransactionService::class)->run(function () use ($request, $wasteHaulingPlan): RedirectResponse|JsonResponse {
            $plan = WasteHaulingPlan::query()->findOrFail($wasteHaulingPlan);
            $user = $request->user();
            $decision = $request->validated('decision');
            $isRequest = $decision === 'request';
            abort_unless($isRequest
                ? $user->id === $plan->created_by && $user->hasPermission('hauling_plans.manage')
                : $user->hasPermission('waste_hauling.'.$decision) && app(ApprovalSeparation::class)->canApprove($user, $plan), 403);
            if ($plan->status !== 'approved' || $isRequest === ($plan->schedule_decision === 'pending')
                || (! $isRequest && $plan->schedule_request_id !== $request->validated('schedule_request_id'))
                || $plan->haulings()->pendingApproval()->exists() || $plan->haulings()->approved()->sum('quantity') >= $plan->quantity) {
                throw ValidationException::withMessages(['decision' => 'Jadwal berubah atau realisasi belum selesai ditinjau. Muat ulang rencana.']);
            }
            if ($isRequest) {
                $date = $request->validated('requested_date');
                if ($date === $plan->planned_date->toDateString() || $date < $plan->wasteRecord->date->toDateString()) {
                    throw ValidationException::withMessages(['requested_date' => 'Pilih tanggal berbeda setelah pencatatan limbah.']);
                }
                $plan->forceFill(['schedule_request_id' => (string) \Illuminate\Support\Str::uuid(), 'schedule_decision' => 'pending',
                    'requested_date' => $date, 'reschedule_reason' => $request->validated('reason'), 'schedule_note' => null]);
            } else {
                if ($decision === 'approve') {
                    if ($plan->requested_date < app(HaulingPlans::class)->actualDateLimit()) {
                        throw ValidationException::withMessages(['decision' => 'Tanggal sudah lewat. Tolak dan minta jadwal baru.']);
                    }
                    $plan->planned_date = $plan->requested_date;
                }
                $plan->schedule_decision = $decision === 'approve' ? 'approved' : 'rejected';
                $plan->schedule_note = $request->validated('reason');
            }
            $plan->save();

            return $this->outcome(true, $isRequest ? 'Perubahan jadwal diajukan.' : 'Keputusan jadwal tersimpan.');
        });
    }

    public function approve(ApproveWasteHaulingRequest $request, string $wasteHaulingPlan): RedirectResponse|JsonResponse
    {
        $this->enabled();
        $plan = WasteHaulingPlan::query()->findOrFail($wasteHaulingPlan);
        if (! $plan->approve(auth()->id(), $request->validated('approval_notes'))) {
            return $this->outcome(false, 'Status rencana telah berubah.');
        }

        return $this->outcome(true, 'Rencana disetujui. Catat realisasi setelah limbah benar-benar keluar.');
    }

    public function reject(RejectWasteHaulingRequest $request, string $wasteHaulingPlan): RedirectResponse|JsonResponse
    {
        $this->enabled();
        $plan = WasteHaulingPlan::query()->findOrFail($wasteHaulingPlan);
        if (! $plan->reject(auth()->id(), $request->validated('rejection_reason'))) {
            return $this->outcome(false, 'Status rencana telah berubah.');
        }

        return $this->outcome(true, 'Rencana ditolak; alokasi dilepas.');
    }

    public function close(CloseWasteHaulingPlanRequest $request, string $wasteHaulingPlan): RedirectResponse|JsonResponse
    {
        $this->enabled();
        $plan = WasteHaulingPlan::query()->findOrFail($wasteHaulingPlan);
        if (! $plan->close(auth()->id(), $request->validated('closure_reason'))) {
            return $this->outcome(false, 'Hanya sisa rencana disetujui yang dapat ditutup.');
        }

        return $this->outcome(true, 'Sisa rencana ditutup. Realisasi sebelumnya tetap tercatat.');
    }

    public function record(WasteRecord $record, ?float $availableQuantity = null, ?bool $viewAll = null): array
    {
        return ['waste_type_id' => $record->waste_type_id, 'waste_type' => $record->wasteType?->only(['name', 'code']),
            'source' => $record->created_by === auth()->id() || ($viewAll ?? $this->all()) ? $record->source : null, 'expiry_date' => $record->expiry_date?->toDateString(), 'id' => $record->id, 'record_number' => $record->record_number, 'date' => $record->date?->toDateString(), 'unit' => $record->unit, 'quantity' => (float) $record->quantity,
            'remaining_quantity' => $record->getRemainingQuantity(), 'available_quantity' => $availableQuantity ?? app(HaulingPlans::class)->availableFor($record)];
    }

    /**
     * @return Closure(string): bool
     */
    private function planPermissionCheck(): Closure
    {
        $user = auth()->user();
        $permissions = [];

        return static function (string $action) use ($user, &$permissions): bool {
            return $permissions[$action] ??= match ($action) {
                'manage' => app(HaulingPlans::class)->canManage($user),
                'schedule' => \Illuminate\Support\Facades\Schema::hasColumn('waste_hauling_plans', 'requested_date'),
                default => $user->hasPermission('waste_hauling.'.$action),
            };
        };
    }

    public function choices(\Illuminate\Support\Collection $plans, ?bool $canAct = null): \Illuminate\Support\Collection
    {
        if ($plans->isEmpty()) {
            return $plans;
        }
        $plans->loadMissing(['wasteRecord.wasteType:id,name', 'createdBy', 'approvedByUser', 'closedByUser', 'haulings']);
        $can = $this->planPermissionCheck();
        $claims = $this->claims($plans);

        return $plans->map(fn ($plan) => $this->serialize($plan, $canAct, $can, $claims));
    }

    private function claims(\Illuminate\Support\Collection $plans): array
    {
        $service = app(\App\Services\PlanHandover::class);
        $user = auth()->user();
        if (! $service->permitted($user)) {
            return [];
        }
        $ids = $plans->pluck('id')->all();

        return $service->states($user, $ids) + array_fill_keys($ids, null);
    }

    public function serialize(WasteHaulingPlan $plan, ?bool $canAct = null, ?Closure $can = null, ?array $claims = null): array
    {
        $plan->loadMissing(['wasteRecord.wasteType:id,name', 'createdBy', 'approvedByUser', 'closedByUser', 'haulings']);
        $approved = (float) $plan->haulings->where('status', 'approved')->sum('quantity');
        $pending = (float) $plan->haulings->where('status', 'pending_approval')->sum('quantity');
        $separated = app(ApprovalSeparation::class)->canApprove(auth()->user(), $plan);
        $can ??= $this->planPermissionCheck();
        $canViewActuals = $plan->haulings->isNotEmpty() && ($can('view_all') || $can('approve') || $can('reject'));
        $canAct ??= $can('view_all') || $plan->created_by === auth()->id() || app(HaulingPlans::class)->canOperatePlan($plan->id);

        $claims ??= $this->claims(collect([$plan]));
        $claim = $claims[$plan->id] ?? null;
        $scheduling = $can('schedule') && $plan->status === 'approved' && $pending === 0.0 && $approved < (float) $plan->quantity;
        $waiting = $plan->schedule_decision === 'pending';
        $needsClaim = array_key_exists($plan->id, $claims) && auth()->user()->hasRole('operator');

        return ['claim' => $claim, 'claim_required' => $needsClaim, 'id' => $plan->id, 'waste_record_id' => $plan->waste_record_id, 'record_number' => $plan->wasteRecord?->record_number, 'source' => $plan->wasteRecord?->created_by === auth()->id() || $can('view_all') ? $plan->wasteRecord?->source : null, 'waste_type' => $plan->wasteRecord?->wasteType?->name,
            'group_number' => $plan->group_number, 'schedule_decision' => $plan->schedule_decision,
            'requested_date' => $plan->requested_date, 'planned_date' => $plan->planned_date?->toDateString(), 'quantity' => (float) $plan->quantity, 'unit' => $plan->unit,
            'notes' => $plan->notes, 'status' => $plan->status, 'created_by' => $plan->createdBy?->only(['id', 'name']),
            'approved_by' => $plan->approvedByUser?->only(['id', 'name']), 'submitted_at' => $plan->submitted_at?->toIso8601String(),
            'approved_at' => $plan->approved_at?->toIso8601String(), 'approval_notes' => $plan->approval_notes, 'rejection_reason' => $plan->rejection_reason,
            'closed_by' => $plan->closedByUser?->only(['id', 'name']), 'closed_at' => $plan->closed_at?->toIso8601String(), 'closure_reason' => $plan->closure_reason,
            'approved_actual_quantity' => $approved, 'pending_actual_quantity' => $pending,
            'remaining_plan_quantity' => ! in_array($plan->status, ['pending_approval', 'approved'], true) ? 0 : max(0, round((float) $plan->quantity - $approved - $pending, 2)),
            'abilities' => [
                'can_request_schedule' => $scheduling && ! $waiting && $plan->created_by === auth()->id() && $can('manage'),
                'can_approve_schedule' => $scheduling && $waiting && $separated && $can('approve'),
                'can_reject_schedule' => $scheduling && $waiting && $separated && $can('reject'),
                'can_approve' => $separated && $plan->canBeApproved() && $can('approve'),
                'can_reject' => $separated && $plan->canBeApproved() && $can('reject'),
                'can_close' => $separated && $plan->canBeClosed() && $pending === 0.0 && $can('approve'),
                'can_realize' => $canAct && (! $needsClaim || ($claim['mine'] ?? false)) && $plan->schedule_decision !== 'pending' && $plan->status === 'approved' && $approved + $pending < (float) $plan->quantity && $can('submit') && $can('create')],
            'actuals' => $plan->haulings->filter(fn ($row) => $canViewActuals || $plan->created_by === auth()->id() || $row->created_by === auth()->id())->values()->map(fn ($row) => ['id' => $row->id, 'can_view' => $canViewActuals || $row->created_by === auth()->id(), 'hauling_number' => $row->hauling_number, 'hauling_date' => $row->hauling_date?->toDateString(), 'quantity' => (float) $row->quantity, 'unit' => $row->unit, 'status' => $row->status])->all()];
    }
}
