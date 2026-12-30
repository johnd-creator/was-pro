<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Applies the approved AK-02 role/permission pairs to existing installations
 * without rerunning seeders that use sync(). Only the listed pairs change:
 * extra grants on standard roles and custom roles are preserved (custom roles
 * holding a removed slug are flagged for the reviewer instead of touched).
 * Running the command twice produces the same result.
 */
class SyncStandardRolePermissions extends Command
{
    /**
     * Approved pair changes: role slug => [attach slugs, detach slugs].
     *
     * @var array<string, array{0: list<string>, 1: list<string>}>
     */
    private const APPROVED_PAIRS = [
        'super_admin' => [[
            'b3_dashboard.view', 'b3_reports.view', 'b3_balance.view', 'b3_reports.export', 'hauling_plans.manage',
            'waste_sources.view', 'waste_sources.create', 'waste_sources.edit',
        ], []],
        'admin' => [[
            'b3_dashboard.view', 'b3_reports.view', 'b3_balance.view', 'b3_reports.export', 'hauling_plans.manage',
            'waste_sources.view', 'waste_sources.create', 'waste_sources.edit',
        ], []],
        'supervisor' => [[
            'b3_dashboard.view', 'b3_reports.view', 'b3_balance.view', 'b3_reports.export', 'hauling_plans.manage',
            'waste_sources.view', 'waste_sources.create', 'waste_sources.edit',
            'faba_master.view', 'faba_master.create', 'faba_master.edit',
            'team.view', 'users.send_password_reset',
        ], ['users.view', 'roles.view']],
        'coordinator' => [[
            'hauling_plans.manage',
            'waste_categories.create', 'waste_categories.edit',
            'waste_characteristics.create', 'waste_characteristics.edit',
            'waste_types.create', 'waste_types.edit',
            'waste_sources.view', 'waste_sources.create', 'waste_sources.edit',
            'vendors.create', 'vendors.edit',
            'faba_master.view', 'faba_master.create', 'faba_master.edit',
            'team.view', 'users.send_password_reset',
        ], []],
        'operator' => [[], [
            'faba_master.view', 'faba_master.create', 'faba_master.edit',
            'waste_sources.view', 'waste_sources.create', 'waste_sources.edit', 'operational_audit.view',
            'waste_records.view_all',
            'faba_dashboard.view',
            'faba_recaps.view',
            'faba_reports.export',
            'faba_adjustments.view', 'faba_adjustments.create', 'faba_adjustments.edit',
            'faba_approvals.view', 'faba_approvals.submit',
            'waste_categories.view', 'waste_characteristics.view', 'waste_types.view', 'vendors.view',
        ]],
    ];

    /** Permissions that must exist before pairs can be applied. */
    private const NEW_PERMISSIONS = [
        ['name' => 'Master FABA view', 'slug' => 'faba_master.view', 'module' => 'operational_tools', 'description' => 'Kelola referensi FABA organisasi'],
        ['name' => 'Master FABA create', 'slug' => 'faba_master.create', 'module' => 'operational_tools', 'description' => 'Kelola referensi FABA organisasi'],
        ['name' => 'Master FABA edit', 'slug' => 'faba_master.edit', 'module' => 'operational_tools', 'description' => 'Kelola referensi FABA organisasi'],
        ['name' => 'View B3 Dashboard', 'slug' => 'b3_dashboard.view', 'module' => 'b3_dashboard', 'description' => 'View the B3 analytics dashboard'],
        ['name' => 'View B3 Reports', 'slug' => 'b3_reports.view', 'module' => 'b3_reports', 'description' => 'View B3 report pages'],
        ['name' => 'Export B3 Reports', 'slug' => 'b3_reports.export', 'module' => 'b3_reports', 'description' => 'Export B3 records, balance and reports as CSV, XLSX or PDF'],
        ['name' => 'View B3 Balance', 'slug' => 'b3_balance.view', 'module' => 'b3_balance', 'description' => 'View the B3 waste balance report'],
        ['name' => 'Manage Hauling Plans', 'slug' => 'hauling_plans.manage', 'module' => 'waste_hauling', 'description' => 'Create and manage hauling plans separate from realizing them'],
        ['name' => 'View Team', 'slug' => 'team.view', 'module' => 'users', 'description' => 'View the local team directory'],
        ['name' => 'Send Password Reset', 'slug' => 'users.send_password_reset', 'module' => 'users', 'description' => 'Send a password reset link to a teammate; the account owner sets the new password'],
        ['name' => 'View Waste Sources', 'slug' => 'waste_sources.view', 'module' => 'waste_sources', 'description' => 'View waste sources'],
        ['name' => 'Create Waste Sources', 'slug' => 'waste_sources.create', 'module' => 'waste_sources', 'description' => 'Create waste sources'],
        ['name' => 'Edit Waste Sources', 'slug' => 'waste_sources.edit', 'module' => 'waste_sources', 'description' => 'Edit waste sources'],
    ];

    protected $signature = 'permissions:sync-standard
        {--dry-run : Tampilkan pratinjau perubahan tanpa menulis basis data}
        {--role=* : Batasi ke slug peran standar tertentu}';

    protected $description = 'Terapkan pasangan peran-izin standar yang disetujui (AK-02) pada instalasi lama; peran kustom tidak diubah';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $roleFilter = array_filter((array) $this->option('role'));
        $unknownFilters = array_diff($roleFilter, array_keys(self::APPROVED_PAIRS));
        if ($unknownFilters !== []) {
            $this->components->error('Peran tidak dikenal: '.implode(', ', $unknownFilters));

            return self::FAILURE;
        }

        $plans = collect(self::APPROVED_PAIRS)
            ->when($roleFilter !== [], fn ($pairs) => $pairs->only($roleFilter))
            ->map(fn (array $pairs, string $slug): ?array => $this->planFor($slug, $pairs[0], $pairs[1]))
            ->filter();

        if ($plans->flatMap(fn (array $plan) => [...$plan['attach'], ...$plan['detach']])->isEmpty()) {
            $this->components->info('Tidak ada perubahan pasangan peran-izin yang diperlukan. Eksekusi ulang menghasilkan keadaan sama.');

            return self::SUCCESS;
        }

        foreach ($plans as $plan) {
            $this->renderPlan($plan);
        }

        $this->flagCustomRoleConflicts();
        $this->renderOrganizationImpact($plans);

        if ($dryRun) {
            $this->components->info('Mode pratinjau: tidak ada perubahan yang ditulis.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($plans): void {
            $this->ensurePermissions();
            foreach ($plans as $plan) {
                $plan['role']->permissions()->syncWithoutDetaching(
                    Permission::query()->whereIn('slug', $plan['attach'])->pluck('id')->all());
                $plan['role']->permissions()->detach(
                    Permission::query()->whereIn('slug', $plan['detach'])->pluck('id')->all());
            }
        });

        $this->components->info('Pasangan peran-izin standar diperbarui. Jalankan ulang untuk memastikan tidak ada sisa perubahan.');

        return self::SUCCESS;
    }

    /**
     * @return array{role: Role, slug: string, attach: list<string>, detach: list<string>}
     */
    private function planFor(string $slug, array $attachSlugs, array $detachSlugs): ?array
    {
        $role = Role::query()->where('slug', $slug)->first();
        if (! $role) {
            return null;
        }

        $current = $role->permissions()->pluck('slug');

        return [
            'role' => $role,
            'slug' => $slug,
            'attach' => array_values(array_diff($attachSlugs, $current->all())),
            'detach' => array_values(array_intersect($detachSlugs, $current->all())),
        ];
    }

    private function renderPlan(array $plan): void
    {
        $this->components->twoColumnDetail('<fg=white;options=bold>'.$plan['role']->name.'</> ('.$plan['slug'].')', '');

        foreach ($plan['attach'] as $slug) {
            $this->components->twoColumnDetail('  + '.$slug, 'attach');
        }
        foreach ($plan['detach'] as $slug) {
            $this->components->twoColumnDetail('  - '.$slug, 'detach');
        }
        if ($plan['attach'] === [] && $plan['detach'] === []) {
            $this->components->twoColumnDetail('  (tidak ada perubahan)', 'ok');
        }
    }

    private function flagCustomRoleConflicts(): void
    {
        $detached = collect(self::APPROVED_PAIRS)->flatMap(fn (array $pairs) => $pairs[1])->unique()->all();
        $conflicts = Role::query()
            ->whereNotIn('slug', array_keys(self::APPROVED_PAIRS))
            ->whereHas('permissions', fn ($query) => $query->whereIn('slug', $detached))
            ->withCount('users')
            ->get();

        if ($conflicts->isEmpty()) {
            return;
        }

        $this->components->warn('Peran kustom berikut tetap memiliki izin yang dicabut dari Operator; tinjau sebelum aktivasi (tidak diubah oleh perintah ini):');
        foreach ($conflicts as $role) {
            $this->components->twoColumnDetail('  '.$role->name.' ('.$role->slug.')', $role->users_count.' pengguna');
        }
    }

    private function renderOrganizationImpact(iterable $plans): void
    {
        $roleIds = collect($plans)->pluck('role.id')->all();
        if ($roleIds === []) {
            return;
        }

        $impact = User::query()
            ->whereIn('role_id', $roleIds)
            ->join('organizations', 'organizations.id', '=', 'users.organization_id')
            ->groupBy('organizations.id', 'organizations.name')
            ->selectRaw('organizations.id, organizations.name, count(*) as users')
            ->orderBy('organizations.name')
            ->get();

        if ($impact->isEmpty()) {
            return;
        }

        $this->components->info('Dampak per organisasi (jumlah akun dengan peran terdampak):');
        foreach ($impact as $row) {
            $this->components->twoColumnDetail('  '.$row->name, $row->users.' akun');
        }
    }

    private function ensurePermissions(): void
    {
        foreach (self::NEW_PERMISSIONS as $permission) {
            Permission::query()->firstOrCreate(['slug' => $permission['slug']], $permission);
        }
    }
}
