<?php

namespace App\Services;

use App\Models\FabaMovement;
use App\Models\User;
use App\Models\WasteHauling;
use App\Models\WasteRecord;
use Illuminate\Support\Facades\DB;

class DailyWorkQueue
{
    public function records(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return WasteRecord::query()->byUser($user->id)
            ->where(function ($tasks): void {
                $tasks->where('status', 'pending_review')->orWhere(function ($revisions): void {
                    $revisions->where('status', 'rejected')->whereNotExists(function ($audit): void {
                        $audit->selectRaw('1')->from('operational_audit_logs')
                            ->where('module', 'waste_records')
                            ->where('action', 'reconciliation_followup_closed')
                            ->whereColumn('reference_id', 'waste_records.id')
                            ->where(function ($cycle): void {
                                $cycle->whereNull('waste_records.submitted_at')
                                    ->orWhereColumn('operational_audit_logs.created_at', '>=', 'waste_records.submitted_at');
                            });
                    });
                });
            });
    }

    public function returnPage(\Illuminate\Http\Request $request): ?\Illuminate\Http\RedirectResponse
    {
        if (! $request->has('queue_page') || ! $request->user()?->hasRole('operator')) {
            return null;
        }

        return redirect()->route('dashboard', ['queue' => 'revision', 'queue_page' => max(1, $request->integer('queue_page'))])->with('focusQueue', true);
    }

    public function summary(User $user, string $group = 'revision', int $page = 1, int $size = 5): ?array
    {
        if ($user->isSuperAdmin() || ! $user->organization_id || ! $user->hasRole('operator') || ! $user->role?->is_active) {
            return null;
        }
        $queries = [];
        if ($user->hasPermission('waste_records.view_own')) {
            $canEdit = $user->hasPermission('waste_records.edit_own') && $user->hasPermission('waste_records.submit') ? 'revision' : 'help';
            $queries[] = $this->records($user)->selectRaw("id, 'records' AS kind, record_number AS title, quantity, unit, rejection_reason AS reason, case when status='pending_review' then coalesce(submitted_at,updated_at) else coalesce((select max(a.created_at) from operational_audit_logs a where a.module='waste_records' and a.reference_id=waste_records.id and a.details->'after'->>'status'='rejected' and a.details->'before'->>'status'='pending_review'),updated_at) end AS moment, CASE WHEN status='pending_review' THEN 'waiting' ELSE ?::text END AS bucket", [$canEdit]);
        }
        if ($user->hasPermission('waste_hauling.view_own')) {
            $queries[] = WasteHauling::query()->where('created_by', $user->id)->whereIn('status', ['pending_approval', 'rejected'])
                ->selectRaw("id, 'haulings' AS kind, hauling_number AS title, quantity, unit, rejection_reason AS reason, coalesce(approved_at,updated_at) AS moment, CASE WHEN status='rejected' THEN 'help' ELSE 'waiting' END AS bucket");
        }
        foreach (['production' => FabaMovement::productionTypeOptions(), 'utilization' => FabaMovement::utilizationTypeOptions()] as $module => $types) {
            if (! $user->hasPermission("faba_{$module}.view")) {
                continue;
            }
            $canEdit = $user->hasPermission("faba_{$module}.edit") ? 'revision' : 'help';
            $queries[] = FabaMovement::query()->where('created_by', $user->id)->whereIn('movement_type', $types)
                ->whereIn('approval_status', ['rejected', 'pending_approval'])
                ->selectRaw("id, ?::text AS kind, coalesce(document_number,concat(material_type,' · ',transaction_date)) AS title, quantity, unit, rejection_note AS reason, coalesce(rejected_at,submitted_at,updated_at) AS moment, CASE WHEN approval_status='pending_approval' THEN 'waiting' WHEN EXISTS (select 1 from faba_monthly_approvals m where m.year=faba_movements.period_year and m.month=faba_movements.period_month and m.status in ('submitted','approved')) THEN 'help' ELSE ?::text END AS bucket", ['faba.'.$module, $canEdit]);
        }
        $counts = ['revision' => 0, 'waiting' => 0, 'help' => 0];
        if (! $queries) {
            return ['counts' => $counts, 'items' => [], 'group' => $group, 'page' => 1, 'pages' => 1];
        }
        $union = array_shift($queries)->toBase();
        foreach ($queries as $query) {
            $union->unionAll($query->toBase());
        }
        $base = DB::query()->fromSub($union, 'work');
        $counts = array_replace($counts, (clone $base)->selectRaw('bucket,count(*) as n')->groupBy('bucket')->pluck('n', 'bucket')->map(fn ($n) => (int) $n)->all());
        $pages = max(1, (int) ceil($counts[$group] / $size));
        $page = min($pages, max(1, $page));
        $items = $base->where('bucket', $group)->orderBy('moment')->orderBy('kind')->orderBy('id')->forPage($page, $size)->get()->map(function ($row) use ($group, $page) {
            $label = match ($row->kind) {
                'records' => 'B3','haulings' => 'Realisasi angkut','faba.production' => 'Produksi FABA',default => 'Pemanfaatan FABA'
            };
            $action = $group === 'revision' ? 'edit' : 'show';

            return ['id' => $row->id, 'kind' => $row->kind, 'title' => $label.' · '.$row->title, 'quantity' => (float) $row->quantity, 'unit' => $row->unit, 'reason' => $group === 'waiting' ? null : $row->reason, 'time' => $row->moment, 'href' => route('waste-management.'.$row->kind.'.'.$action, [$row->id, ...($action === 'edit' ? ['queue_page' => $page] : [])], false)];
        })->all();

        return compact('counts', 'items', 'group', 'page', 'pages') + ['preview' => $size === 5];
    }
}
