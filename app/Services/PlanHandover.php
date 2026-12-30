<?php

namespace App\Services;

use App\Models\User;
use App\Models\WasteHaulingPlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class PlanHandover
{
    public function enabled(): bool
    {
        return config('hauling-plans.handover', false) && app(HaulingPlans::class)->enabled() && Schema::hasTable('hauling_plan_claims');
    }

    public function operator(User $user): bool
    {
        return ! $user->isSuperAdmin() && $user->organization_id && $user->role?->is_active && $user->hasRole('operator')
            && $user->hasPermission('waste_hauling.view_own') && $user->hasPermission('waste_hauling.create') && $user->hasPermission('waste_hauling.submit');
    }

    private function supervisor(User $user): bool
    {
        return ! $user->isSuperAdmin() && $user->organization_id && $user->role?->is_active && $user->hasRole('supervisor')
            && $user->hasPermission('waste_hauling.view_all') && $user->hasPermission('waste_hauling.approve');
    }

    public function permitted(User $user): bool
    {
        return $this->enabled() && ($this->operator($user) || $this->supervisor($user))
            && app(OperationalInbox::class)->organization()?->id === $user->organization_id;
    }

    public function current(string $planId): ?object
    {
        return DB::table('hauling_plan_claims')->where('plan_id', $planId)->latest('id')->first();
    }

    public function panel(User $actor): ?array
    {
        if (! $this->permitted($actor)) {
            return null;
        }
        $members = User::where('organization_id', $actor->organization_id)->where('is_super_admin', false)
            ->whereHas('role', fn ($q) => $q->where('slug', 'operator')->where('is_active', true))->orderBy('name')->get(['id', 'name']);

        return ['supervisor' => $this->supervisor($actor), 'members' => $members->where('id', '!=', $actor->id)->values()->all()];
    }

    public function states(User $actor, array $ids): array
    {
        if (! $ids || ! $this->permitted($actor)) {
            return [];
        }
        $rows = DB::table('hauling_plan_claims')->whereIn('plan_id', $ids)->where('organization_id', $actor->organization_id)
            ->selectRaw('DISTINCT ON (plan_id) *')->orderBy('plan_id')->orderByDesc('id')->get();
        $names = User::where('organization_id', $actor->organization_id)->whereIn('id', $rows->pluck('owner_id')->merge($rows->pluck('recipient_id')))->pluck('name', 'id');

        $supervisor = $this->supervisor($actor);

        return $rows->mapWithKeys(fn ($row) => [$row->plan_id => ['version' => $row->id, 'owner' => $names[$row->owner_id] ?? null, 'mine' => $row->owner_id === $actor->id,
            'recipient' => $names[$row->recipient_id] ?? null, 'offered' => $row->recipient_id === $actor->id, 'at' => $row->created_at, 'reason' => $supervisor || $row->owner_id === $actor->id || $row->recipient_id === $actor->id ? $row->reason : null]])->all();
    }

    public function change(User $actor, string $id, array $data): void
    {
        abort_unless($this->permitted($actor), 403);
        app(OperationalTransactionService::class)->run(function () use ($actor, $id, $data): void {
            $plans = app(HaulingPlans::class);
            $manager = $this->supervisor($actor);
            $plan = ($manager ? WasteHaulingPlan::query() : $plans->operatorPlans())->whereKey($id)->lockForUpdate()->firstOrFail();
            $balance = round((float) $plan->quantity - (float) $plan->haulings()->whereIn('status', ['approved', 'pending_approval'])->sum('quantity'), 2);
            $previous = $this->current($id);
            if (! $plan->canBeClosed() || $balance <= 0 || $plan->planned_date->toDateString() > $plans->actualDateLimit() || ($previous->id ?? 0) !== (int) $data['version']) {
                throw ValidationException::withMessages(['action' => 'Jadwal atau petugas berubah. Muat ulang sebelum melanjutkan.']);
            }
            $owner = $previous->owner_id ?? null;
            $recipient = null;
            $action = $data['action'];
            if ($action === 'claim') {
                abort_unless(! $manager && ! $owner, 403);
                $owner = $actor->id;
            } elseif ($action === 'accept') {
                abort_unless(! $manager && ($previous->recipient_id ?? null) === $actor->id, 403);
                $owner = $actor->id;
            } elseif ($action === 'withdraw') {
                abort_unless(! $manager && $owner === $actor->id && $previous->recipient_id, 403);
            } else {
                abort_unless(($action === 'assign' && $manager) || ($action === 'offer' && ! $manager && $owner === $actor->id && ! $previous->recipient_id), 403);
                $target = User::where('organization_id', $actor->organization_id)->findOrFail($data['recipient']);
                abort_unless($this->operator($target) && $target->id !== $owner, 403);
                if ($manager) {
                    $owner = $target->id;
                } else {
                    $recipient = $target->id;
                }
            }
            DB::table('hauling_plan_claims')->insert(['organization_id' => $actor->organization_id, 'actor_id' => $actor->id, 'owner_id' => $owner,
                'recipient_id' => $recipient, 'plan_id' => $id, 'remaining' => $balance, 'reason' => $data['reason'] ?? null, 'action' => $action,
                'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
