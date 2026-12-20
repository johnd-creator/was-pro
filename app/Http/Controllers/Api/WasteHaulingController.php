<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\WasteManagement\ApproveWasteHaulingRequest;
use App\Http\Requests\WasteManagement\RejectWasteHaulingRequest;
use App\Http\Requests\WasteManagement\WasteHaulingRequest;
use App\Models\User;
use App\Models\WasteHauling;
use App\Models\WasteRecord;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WasteHaulingController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $this->canListBacklog($user)) {
            return $this->error('Anda tidak memiliki izin untuk melihat limbah belum terkelola.', 'FORBIDDEN', status: 403);
        }

        $query = WasteRecord::query()
            ->with([
                'wasteType.category',
                'wasteType.characteristic',
                'haulings' => fn ($query) => $query->with('vendor')->orderByDesc('hauling_date')->orderByDesc('created_at'),
            ])
            ->approved()
            ->orderByDesc('date')->orderByDesc('id');

        if (! $user->hasPermission('waste_hauling.view_all')) {
            $query->where('created_by', $user->id);
        }

        $records = $query
            ->get()
            ->filter(fn (WasteRecord $record): bool => $record->getRemainingQuantity() > 0)
            ->values()
            ->map(fn (WasteRecord $record): array => $this->serializeBacklogRecord($record, $user))
            ->all();

        return $this->collection($records, $request, meta: [
            'count' => count($records),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function history(Request $request, string $wasteRecord): JsonResponse
    {
        $user = $request->user();
        $record = WasteRecord::query()
            ->with(['wasteType.category', 'haulings.vendor', 'haulings.createdBy', 'haulings.approvedByUser'])
            ->findOrFail($wasteRecord);

        if (! $this->canViewRecordForHauling($user, $record)) {
            return $this->error('Anda tidak memiliki izin untuk melihat riwayat pengangkutan limbah ini.', 'FORBIDDEN', status: 403);
        }

        return $this->success([
            'record' => $this->serializeBacklogRecord($record, $user),
            'haulings' => $record->haulings
                ->sortByDesc('created_at')
                ->values()
                ->map(fn (WasteHauling $hauling): array => $this->serializeHauling($hauling, $user))
                ->all(),
        ]);
    }

    public function store(WasteHaulingRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasPermission('waste_hauling.create') && ! $user->hasPermission('waste_hauling.submit')) {
            return $this->error('Anda tidak memiliki izin untuk membuat pengajuan pengangkutan.', 'FORBIDDEN', status: 403);
        }

        $record = WasteRecord::query()->with('haulings')->findOrFail($request->validated('waste_record_id'));

        if (! $record->isApproved()) {
            return $this->error('Hanya limbah yang sudah disetujui yang dapat diajukan angkut.', 'CONFLICT', status: 409);
        }

        $planId = $request->validated('waste_hauling_plan_id');
        if ($planId && (! $user->hasPermission('waste_hauling.submit') || ! $user->hasPermission('waste_hauling.create'))) {
            return $this->error('Izin realisasi tidak lengkap.', 'FORBIDDEN', status: 403);
        }
        if (! $this->canViewRecordForHauling($user, $record) && ! app(\App\Services\HaulingPlans::class)->canOperatePlan($planId, $record->id)) {
            return $this->error('Anda tidak memiliki izin untuk mengajukan pengangkutan untuk limbah ini.', 'FORBIDDEN', status: 403);
        }

        $quantity = (float) $request->validated('quantity');
        $availableQuantity = max(0, app(\App\Services\HaulingPlans::class)->availableFor($record, $request->validated('waste_hauling_plan_id')));

        if ($quantity > $availableQuantity) {
            $message = "Jumlah angkut melebihi sisa yang bisa diajukan. Tersedia {$availableQuantity} {$record->unit}.";

            return $this->error($message, 'VALIDATION_ERROR', [
                'quantity' => [$message],
            ], 422);
        }

        $hauling = WasteHauling::query()->create([
            ...app(\App\Services\HaulingMetadata::class)->attributes($request),
            ...($request->validated('waste_hauling_plan_id') ? ['waste_hauling_plan_id' => $request->validated('waste_hauling_plan_id')] : []),
            'hauling_number' => '',
            'waste_record_id' => $record->id,
            'hauling_date' => $request->validated('hauling_date'),
            'quantity' => $quantity,
            'unit' => $record->unit,
            'notes' => $request->validated('notes'),
            'status' => 'pending_approval',
            'submitted_by' => $user->id,
            'submitted_at' => now(),
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);
        app(\App\Services\GeoService::class)->capture($hauling, 'hauling');

        return $this->success($this->serializeHauling($hauling, $user), 'Pengajuan pengangkutan berhasil dibuat.', status: 201);
    }

    public function show(Request $request, string $wasteHauling): JsonResponse
    {
        $user = $request->user();
        $hauling = $this->findHaulingOrFail($wasteHauling);

        if (! $this->canAccessHauling($user, $hauling) && ! $user->hasPermission('waste_hauling.approve') && ! $user->hasPermission('waste_hauling.reject')) {
            return $this->error('Anda tidak memiliki izin untuk melihat pengajuan ini.', 'FORBIDDEN', status: 403);
        }

        return $this->success($this->serializeHauling($hauling, $user) + ['locations' => app(\App\Services\GeoService::class)->detail($hauling, 'hauling')]);
    }

    public function attachment(Request $request, string $wasteHauling): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $hauling = $this->findHaulingOrFail($wasteHauling);
        $user = $request->user();
        abort_unless($this->canAccessHauling($user, $hauling) || $user->hasPermission('waste_hauling.approve') || $user->hasPermission('waste_hauling.reject'), 403);

        return app(\App\Services\HaulingMetadata::class)->download($hauling);
    }

    public function pendingApproval(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasPermission('waste_hauling.approve') && ! $user->hasPermission('waste_hauling.reject')) {
            return $this->error('Anda tidak memiliki izin untuk melihat antrean approval pengangkutan.', 'FORBIDDEN', status: 403);
        }

        /** @var LengthAwarePaginator $haulings */
        $haulings = WasteHauling::query()
            ->with(['vendor', 'wasteRecord.wasteType.category', 'createdBy', 'submittedByUser'])
            ->pendingApproval()
            ->orderByDesc('submitted_at')
            ->paginate($this->resolvePerPage($request))
            ->withQueryString();

        return $this->success(
            collect($haulings->items())->map(fn (WasteHauling $hauling): array => $this->serializeHauling($hauling, $user))->all(),
            meta: [
                'pagination' => $this->paginationMeta($haulings),
                'server_time' => now()->toIso8601String(),
            ],
        );
    }

    public function approve(ApproveWasteHaulingRequest $request, string $wasteHauling): JsonResponse
    {
        $user = $request->user();
        $hauling = $this->findHaulingOrFail($wasteHauling);

        if (! $user->hasPermission('waste_hauling.approve')) {
            return $this->error('Anda tidak memiliki izin untuk menyetujui pengangkutan.', 'FORBIDDEN', status: 403);
        }

        $hauling->loadMissing('wasteRecord.haulings');
        $record = $hauling->wasteRecord;
        $availableQuantity = max(0, app(\App\Services\HaulingPlans::class)->availableFor($record, $hauling->waste_hauling_plan_id, $hauling->id));

        if ((float) $hauling->quantity > $availableQuantity) {
            return $this->error('Jumlah pengangkutan tidak lagi valid karena sisa limbah telah berubah.', 'CONFLICT', status: 409);
        }

        if (! $hauling->approve($user->id, $request->validated('approval_notes'))) {
            return $this->error('Pengajuan ini tidak dapat disetujui pada status saat ini.', 'CONFLICT', status: 409);
        }

        return $this->success($this->serializeHauling($hauling->fresh([
            'wasteRecord.wasteType.category',
            'createdBy',
            'submittedByUser',
            'approvedByUser',
        ]), $user), 'Pengajuan pengangkutan berhasil disetujui.');
    }

    public function reject(RejectWasteHaulingRequest $request, string $wasteHauling): JsonResponse
    {
        $user = $request->user();
        $hauling = $this->findHaulingOrFail($wasteHauling);

        if (! $user->hasPermission('waste_hauling.reject')) {
            return $this->error('Anda tidak memiliki izin untuk menolak pengangkutan.', 'FORBIDDEN', status: 403);
        }

        if (! $hauling->reject($user->id, $request->validated('rejection_reason'))) {
            return $this->error('Pengajuan ini tidak dapat ditolak pada status saat ini.', 'CONFLICT', status: 409);
        }

        return $this->success($this->serializeHauling($hauling->fresh([
            'wasteRecord.wasteType.category',
            'createdBy',
            'submittedByUser',
            'approvedByUser',
        ]), $user), 'Pengajuan pengangkutan berhasil ditolak.');
    }

    public function cancel(Request $request, string $wasteHauling): JsonResponse
    {
        $user = $request->user();
        $hauling = $this->findHaulingOrFail($wasteHauling);

        if (! $user->hasPermission('waste_hauling.cancel') || ! $this->canAccessHauling($user, $hauling)) {
            return $this->error('Anda tidak memiliki izin untuk membatalkan pengajuan ini.', 'FORBIDDEN', status: 403);
        }

        if (! $hauling->cancel()) {
            return $this->error('Pengajuan ini tidak dapat dibatalkan pada status saat ini.', 'CONFLICT', status: 409);
        }

        return $this->success($this->serializeHauling($hauling->fresh([
            'wasteRecord.wasteType.category',
            'createdBy',
            'submittedByUser',
            'approvedByUser',
        ]), $user), 'Pengajuan pengangkutan berhasil dibatalkan.');
    }

    protected function canListBacklog(User $user): bool
    {
        return $user->hasPermission('waste_hauling.view_all') || $user->hasPermission('waste_hauling.view_own');
    }

    protected function canViewRecordForHauling(User $user, WasteRecord $record): bool
    {
        if ($user->hasPermission('waste_hauling.view_all')) {
            return true;
        }

        return $user->hasPermission('waste_hauling.view_own') && (string) $record->created_by === (string) $user->id;
    }

    protected function canAccessHauling(User $user, WasteHauling $hauling): bool
    {
        if ($user->hasPermission('waste_hauling.view_all')) {
            return true;
        }

        return $user->hasPermission('waste_hauling.view_own') && (string) $hauling->created_by === (string) $user->id;
    }

    protected function serializeBacklogRecord(WasteRecord $record, User $user): array
    {
        return [
            'actual_date_limit' => app(\App\Services\HaulingPlans::class)->actualDateLimit(),
            'actual_date_timezone' => app(\App\Services\HaulingPlans::class)->timezone(),
            'id' => $record->id,
            'record_number' => $record->record_number,
            'date' => $record->date?->format('Y-m-d'),
            'quantity' => (float) $record->quantity,
            'unit' => $record->unit,
            'source' => $record->source,
            'status' => $record->status,
            'waste_type' => $record->wasteType ? [
                'id' => $record->wasteType->id,
                'name' => $record->wasteType->name,
                'code' => $record->wasteType->code,
                'category' => $record->wasteType->category ? [
                    'id' => $record->wasteType->category->id,
                    'name' => $record->wasteType->category->name,
                    'code' => $record->wasteType->category->code,
                ] : null,
            ] : null,
            'approved_hauled_quantity' => $record->getApprovedHauledQuantity(),
            'remaining_quantity' => $record->getRemainingQuantity(),
            'reserved_quantity' => $record->getReservedHaulingQuantity(),
            ...app(\App\Services\HaulingPlans::class)->summary($record),
            'operational_status' => $record->getOperationalStatus(),
            'operational_status_label' => $record->getOperationalStatusLabel(),
            'allowed_actions' => $this->allowedRecordActions($user, $record),
        ];
    }

    protected function serializeHauling(WasteHauling $hauling, User $user): array
    {
        return [
            'actual_date_limit' => app(\App\Services\HaulingPlans::class)->actualDateLimit(),
            'actual_date_timezone' => app(\App\Services\HaulingPlans::class)->timezone(),
            'id' => $hauling->id,
            ...app(\App\Services\HaulingMetadata::class)->serialize($hauling),
            'waste_hauling_plan_id' => $hauling->waste_hauling_plan_id,
            'can_view_plan' => app(\App\Services\HaulingPlans::class)->canViewPlan($hauling),
            'record_kind' => $hauling->waste_hauling_plan_id ? 'planned_actual' : 'legacy_actual',
            'hauling_number' => $hauling->hauling_number,
            'hauling_date' => $hauling->hauling_date?->format('Y-m-d'),
            'quantity' => (float) $hauling->quantity,
            'unit' => $hauling->unit,
            'notes' => $hauling->notes,
            'status' => $hauling->status,
            'status_label' => $hauling->getStatusLabel(),
            'submitted_at' => $hauling->submitted_at?->toIso8601String(),
            'approved_at' => $hauling->approved_at?->toIso8601String(),
            'approval_notes' => $hauling->approval_notes,
            'rejection_reason' => $hauling->rejection_reason,
            'waste_record' => $hauling->wasteRecord ? [
                'id' => $hauling->wasteRecord->id,
                'record_number' => $hauling->wasteRecord->record_number,
                'remaining_quantity' => $hauling->wasteRecord->getRemainingQuantity(),
                'waste_type' => $hauling->wasteRecord->wasteType ? [
                    'name' => $hauling->wasteRecord->wasteType->name,
                ] : null,
            ] : null,
            'created_by' => $hauling->createdBy ? [
                'id' => $hauling->createdBy->id,
                'name' => $hauling->createdBy->name,
            ] : null,
            'submitted_by' => $hauling->submittedByUser ? [
                'id' => $hauling->submittedByUser->id,
                'name' => $hauling->submittedByUser->name,
            ] : null,
            'approved_by' => $hauling->approvedByUser ? [
                'id' => $hauling->approvedByUser->id,
                'name' => $hauling->approvedByUser->name,
            ] : null,
            'allowed_actions' => $this->allowedHaulingActions($user, $hauling),
        ];
    }

    protected function allowedRecordActions(User $user, WasteRecord $record): array
    {
        $actions = [];

        if ($this->canViewRecordForHauling($user, $record)) {
            $actions[] = 'view';
        }

        if ($user->hasPermission('waste_hauling.create') && $record->isApproved() && $record->getRemainingQuantity() > 0) {
            $actions[] = 'create_hauling';
        }

        return $actions;
    }

    protected function allowedHaulingActions(User $user, WasteHauling $hauling): array
    {
        $actions = [];

        if ($this->canAccessHauling($user, $hauling)) {
            $actions[] = 'view';
        }

        if ($user->hasPermission('waste_hauling.approve') && app(\App\Services\ApprovalSeparation::class)->canApprove($user, $hauling) && $hauling->canBeApproved()) {
            $actions[] = 'approve';
        }

        if ($user->hasPermission('waste_hauling.reject') && $hauling->canBeRejected()) {
            $actions[] = 'reject';
        }

        if ($user->hasPermission('waste_hauling.cancel') && $this->canAccessHauling($user, $hauling) && $hauling->canBeCancelled()) {
            $actions[] = 'cancel';
        }

        return $actions;
    }

    protected function findHaulingOrFail(string $id): WasteHauling
    {
        return WasteHauling::query()
            ->with(['vendor', 'wasteRecord.wasteType.category', 'createdBy', 'submittedByUser', 'approvedByUser'])
            ->findOrFail($id);
    }

    protected function resolvePerPage(Request $request): int
    {
        return max(1, min((int) $request->integer('per_page', 15), 100));
    }

    protected function paginationMeta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ];
    }
}
