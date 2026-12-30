<?php

namespace App\Services;

use App\Models\FabaMonthlyApproval;
use App\Models\FabaMovement;
use App\Models\User;
use App\Models\WasteHauling;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DecisionQueue
{
    private function others(Builder $query, User $user, bool $monthly = false): Builder
    {
        foreach ($monthly ? ['submitted_by'] : ['created_by', 'submitted_by'] as $key) {
            $query->where(fn ($q) => $q->whereNull($key)->orWhere($key, '!=', $user->id));
        }

        return $query;
    }

    public function summary(User $user, array $filters): ?array
    {
        if ($user->isSuperAdmin() || ! $user->role?->is_active || ! in_array($user->role->slug, ['coordinator', 'supervisor'], true)) {
            return null;
        }
        $org = app(OperationalInbox::class)->organization();
        if (! $org || ! $user->canAccessOrganization((string) $org->id)) {
            return null;
        }
        $queries = [];
        $mayDecide = fn (string $module) => $user->hasPermission("$module.approve") || $user->hasPermission("$module.reject");
        if ($mayDecide('waste_records') && $user->hasPermission('waste_records.view_all')) {
            $queries[] = $this->others(WasteRecord::query(), $user)->where('status', 'pending_review')
                ->selectRaw("id,'b3' as bucket,'records' as kind,record_number as title,quantity,unit,created_by as author,submitted_at as moment");
        }
        if ($mayDecide('waste_hauling')) {
            $queries[] = $this->others(WasteHauling::query(), $user)->where('status', 'pending_approval')
                ->selectRaw("id,'hauling' as bucket,'haulings' as kind,hauling_number as title,quantity,unit,created_by as author,submitted_at as moment");
            if (app(HaulingPlans::class)->enabled()) {
                $plans = $this->others(WasteHaulingPlan::query(), $user);
                foreach (['hauling-plans', 'schedule'] as $kind) {
                    $schedule = $kind === 'schedule';
                    if ($schedule && ! Schema::hasColumn('waste_hauling_plans', 'requested_date')) {
                        continue;
                    }
                    $queries[] = (clone $plans)->where('status', $schedule ? 'approved' : 'pending_approval')
                        ->when($schedule, fn ($q) => $q->where('schedule_decision', 'pending'))
                        ->selectRaw("id,'hauling' as bucket,?::text as kind", [$kind])
                        ->addSelect(['title' => WasteRecord::query()->select('record_number')->whereColumn('id', 'waste_hauling_plans.waste_record_id')])
                        ->selectRaw('quantity,unit,created_by as author, '.($schedule ? 'updated_at' : 'submitted_at').' as moment');
                }
            }
        }
        if ($mayDecide('faba_approvals')) {
            foreach (['production' => FabaMovement::productionTypeOptions(), 'utilization' => FabaMovement::utilizationTypeOptions(), 'adjustments' => [FabaMovement::TYPE_ADJUSTMENT_IN, FabaMovement::TYPE_ADJUSTMENT_OUT]] as $module => $types) {
                if (! $user->hasPermission("faba_{$module}.view")) {
                    continue;
                }
                $queries[] = $this->others(FabaMovement::query(), $user)->whereIn('movement_type', $types)->where('approval_status', 'pending_approval')
                    ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('faba_monthly_approvals as m')->whereColumn('m.year', 'faba_movements.period_year')->whereColumn('m.month', 'faba_movements.period_month')->whereIn('m.status', ['submitted', 'approved']))
                    ->selectRaw("id,'faba' as bucket,?::text as kind,coalesce(document_number,concat(material_type,' · ',transaction_date)) as title,quantity,unit,created_by as author,submitted_at as moment", ['faba.'.$module]);
            }
            if ($user->hasPermission('faba_approvals.view')) {
                $queries[] = $this->others(FabaMonthlyApproval::query(), $user, true)->where('status', 'submitted')
                    ->selectRaw("id,'faba' as bucket,'period' as kind,concat(year,'-',month) as title,null::numeric as quantity,null::text as unit,submitted_by as author,submitted_at as moment");
            }
        }
        if (! $queries) {
            return null;
        }
        $union = array_shift($queries)->toBase();
        foreach ($queries as $query) {
            $union->unionAll($query->toBase());
        }
        $base = DB::query()->fromSub($union, 'decisions');
        $counts = array_replace(['b3' => 0, 'hauling' => 0, 'faba' => 0], (clone $base)->selectRaw('bucket,count(*) as n')->groupBy('bucket')->pluck('n', 'bucket')->map(fn ($n) => (int) $n)->all());
        $counts['all'] = array_sum($counts);
        $group = $filters['review'] ?? 'all';
        $preview = ! isset($filters['review']);
        $size = $preview ? 4 : 15;
        $pages = max(1, (int) ceil($counts[$group] / $size));
        $page = min($pages, (int) ($filters['review_page'] ?? 1));
        $rows = $base->when($group !== 'all', fn ($q) => $q->where('bucket', $group))->orderBy('moment')->orderBy('kind')->orderBy('id')->forPage($page, $size)->get();
        $names = User::where('organization_id', $org->id)->whereIn('id', $rows->pluck('author'))->pluck('name', 'id');
        $context = ['review' => $group, 'review_page' => $page, 'report' => $filters['month'] ?? null];
        $items = $rows->map(function ($row) use ($names, $context) {
            $kind = $row->kind === 'schedule' ? 'hauling-plans' : $row->kind;
            $period = $kind === 'period';
            $href = $period ? route('waste-management.faba.approvals.review', [...explode('-', $row->title), ...$context], false) : route('waste-management.'.$kind.'.show', [$row->id, ...$context], false);

            return ['id' => $row->id, 'kind' => $row->kind, 'title' => $period ? \Carbon\CarbonImmutable::createFromFormat('!Y-n', $row->title)->locale('id')->translatedFormat('F Y') : $row->title, 'author' => $names[$row->author] ?? null, 'quantity' => $row->quantity === null ? null : (float) $row->quantity, 'unit' => $row->unit, 'age' => $row->moment ? \Carbon\CarbonImmutable::parse($row->moment)->locale('id')->diffForHumans() : null, 'href' => $href];
        })->all();

        return compact('counts', 'group', 'preview', 'page', 'pages', 'items');
    }
}
