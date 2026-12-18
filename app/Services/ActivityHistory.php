<?php

namespace App\Services;

use App\Models\FabaAuditLog;
use App\Models\FabaMovement;
use App\Models\User;

class ActivityHistory
{
    public static function actor(?string $id): array
    {
        $user = auth()->user();
        if (! $id) {
            return [];
        }
        if ($user?->id !== $id) {
            $user = User::query()->find($id);
        }

        return ['actor_name' => $user?->name, 'actor_role' => $user?->role?->name];
    }

    public function journey(\App\Models\WasteRecord $record): array
    {
        $user = auth()->user();
        if (! $user?->hasPermission('operational_audit.view')) {
            return [];
        }
        $viewer = app(OperationalAuditViewer::class);

        return $viewer->query($user)->where(function ($query) use ($record): void {
            $query->where(fn ($q) => $q->where('module', 'waste_records')->where('reference_id', $record->id))
                ->orWhere(fn ($q) => $q->where('module', 'waste_haulings')->whereIn('reference_id', $record->haulings()->select('id')));
            if (app(HaulingPlans::class)->installed()) {
                $query->orWhere(fn ($q) => $q->where('module', 'waste_hauling_plans')->whereIn('reference_id', \App\Models\WasteHaulingPlan::query()->where('waste_record_id', $record->id)->select('id')));
            }
        })->latest()->orderByDesc('id')->get()->map(fn ($log) => $viewer->serialize($log))->all();
    }

    public function operational(string $module, string $id): array
    {
        $user = auth()->user();
        if (! $user?->hasPermission('operational_audit.view')) {
            return [];
        }
        $viewer = app(OperationalAuditViewer::class);

        return $viewer->query($user)->where('module', $module)->where('reference_id', $id)
            ->latest()->orderByDesc('id')->limit(50)->get()->map(fn ($log) => $viewer->serialize($log))->all();
    }

    public function faba(string $id): array
    {
        if (! auth()->user()?->hasPermission('faba_approvals.view')) {
            return [];
        }

        return FabaAuditLog::query()->with('actor:id,name')->where('reference_type', FabaMovement::class)
            ->where('reference_id', $id)->latest()->orderByDesc('id')->limit(50)->get()->map(fn ($log) => [
                'id' => $log->id, 'action' => $log->action, 'summary' => $log->summary,
                'actor_name' => $log->details['actor_name'] ?? $log->actor?->name,
                'actor_role' => $log->details['actor_role'] ?? null,
                'occurred_at' => $log->created_at?->toIso8601String(),
            ])->all();
    }
}
