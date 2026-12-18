<?php

namespace App\Services;

use App\Models\OperationalAuditLog;
use App\Models\WasteHauling;
use App\Models\WasteRecord;
use Illuminate\Database\Eloquent\Model;

class OperationalAuditService
{
    public function record(Model $model, array $before, string $action): void
    {
        if (! $model instanceof WasteRecord && ! $model instanceof WasteHauling && ! $model instanceof \App\Models\WasteHaulingPlan) {
            return;
        }
        $fields = array_flip(['group_number', 'requested_date', 'reschedule_reason', 'schedule_decision', 'schedule_note', 'waste_hauling_plan_id', 'planned_date', 'closed_by', 'closed_at', 'closure_reason', 'quantity', 'unit', 'date', 'hauling_date', 'waste_record_id', 'waste_type_id', 'record_number', 'hauling_number', 'status', 'created_by', 'updated_by', 'submitted_by', 'approved_by', 'deleted_at', 'vendor_id', 'vehicle_number', 'driver_name', 'document_number', 'destination', 'receiver', 'attachment_path', 'source', 'description', 'notes', 'expiry_date', 'rejection_reason', 'approval_notes', 'submitted_at', 'approved_at']);
        $actor = auth()->id();
        if (! $actor && ($before['status'] ?? null) !== $model->status) {
            $actor = match ($model->status) {
                'approved', 'rejected' => $model->approved_by,
                'closed' => $model->closed_by,
                'pending_review', 'pending_approval' => $model->submitted_by,
                default => null,
            };
        }
        OperationalAuditLog::query()->create([
            'actor_id' => $actor,
            'module' => $model->getTable(), 'action' => $action, 'reference_id' => $model->getKey(),
            'details' => [...ActivityHistory::actor($actor), 'before' => array_intersect_key($before, $fields), 'after' => array_intersect_key($model->getAttributes(), $fields)],
        ]);
    }
}
