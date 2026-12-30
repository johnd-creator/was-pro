<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolePermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = Role::all()->keyBy('slug');

        // Super Admin - All permissions
        if ($roles->has('super_admin')) {
            $superAdmin = $roles->get('super_admin');
            $allPermissions = Permission::whereNotIn('slug', OperationalToolsPermissionsSeeder::SLUGS)->pluck('id')->merge($superAdmin->permissions()->whereIn('slug', OperationalToolsPermissionsSeeder::SLUGS)->pluck('permissions.id'));
            $superAdmin->permissions()->sync($allPermissions);
            $this->command->info('Super Admin permissions assigned.');
        }

        // Admin - All permissions except organization management
        if ($roles->has('admin')) {
            $admin = $roles->get('admin');
            $adminPermissions = Permission::where('module', '!=', 'organizations')->whereNotIn('slug', OperationalToolsPermissionsSeeder::SLUGS)->pluck('id')->merge($admin->permissions()->whereIn('slug', OperationalToolsPermissionsSeeder::SLUGS)->pluck('permissions.id'));
            $admin->permissions()->sync($adminPermissions);
            $this->command->info('Admin permissions assigned.');
        }

        // Supervisor - Master data CRUD, View all records, Approve/reject, Transportation CRUD
        if ($roles->has('supervisor')) {
            $supervisor = $roles->get('supervisor');
            $supervisorPermissionSlugs = [
                // Master data
                'waste_categories.view', 'waste_categories.create', 'waste_categories.edit',
                'waste_characteristics.view', 'waste_characteristics.create', 'waste_characteristics.edit',
                'waste_types.view', 'waste_types.create', 'waste_types.edit',
                'waste_sources.view', 'waste_sources.create', 'waste_sources.edit',
                'vendors.view', 'vendors.create', 'vendors.edit',
                // Waste records
                'waste_records.view_all', 'waste_records.view_own', 'waste_records.create', 'waste_records.edit_own',
                'waste_records.approve', 'waste_records.reject', 'waste_records.submit',
                // Waste hauling
                'waste_hauling.view_all', 'waste_hauling.view_own', 'waste_hauling.create', 'waste_hauling.submit',
                'waste_hauling.approve', 'waste_hauling.reject', 'waste_hauling.cancel',
                // Dashboard
                'dashboard.view',
                // B3 analytics (AK-02: separate from record visibility)
                'b3_dashboard.view', 'b3_reports.view', 'b3_balance.view', 'b3_reports.export',
                // Hauling plan management (AK-02: planning separated from realization)
                'hauling_plans.manage',
                'faba_dashboard.view',
                'faba_production.view', 'faba_production.create', 'faba_production.edit',
                'faba_utilization.view', 'faba_utilization.create', 'faba_utilization.edit',
                'faba_adjustments.view', 'faba_adjustments.create', 'faba_adjustments.edit', 'faba_adjustments.delete',
                'faba_recaps.view', 'faba_opening_balance.manage',
                'faba_approvals.view', 'faba_approvals.submit', 'faba_approvals.approve', 'faba_approvals.reject', 'faba_approvals.reopen',
                'faba_reports.export',
                // Team directory and assisted password recovery (AK-03)
                'faba_master.view', 'faba_master.create', 'faba_master.edit',
                'team.view', 'users.send_password_reset',
            ];
            $supervisorPermissions = Permission::whereIn('slug', $supervisorPermissionSlugs)->pluck('id');
            $supervisor->permissions()->sync($supervisorPermissions->merge($supervisor->permissions()->whereIn('slug', OperationalToolsPermissionsSeeder::SLUGS)->pluck('permissions.id')));
            $this->command->info('Supervisor permissions assigned.');
        }

        // Operator - Own daily cycle only: create, fix and submit own transactions.
        // AK-02: removed view_all, B3/FABA analytics, recap, stock corrections,
        // monthly approvals, exports, audit and master data pages.
        if ($roles->has('operator')) {
            $operator = $roles->get('operator');
            $operatorPermissionSlugs = [
                // Waste records (own only)
                'waste_records.view_own', 'waste_records.create', 'waste_records.edit_own', 'waste_records.submit',
                // Waste hauling (own realizations)
                'waste_hauling.view_own', 'waste_hauling.create', 'waste_hauling.submit', 'waste_hauling.cancel',
                // Daily home page
                'dashboard.view',
                // FABA daily input
                'faba_production.view', 'faba_production.create', 'faba_production.edit',
                'faba_utilization.view', 'faba_utilization.create', 'faba_utilization.edit',
            ];
            $operatorPermissions = Permission::whereIn('slug', $operatorPermissionSlugs)->pluck('id');
            $operator->permissions()->sync($operatorPermissions);
            $this->command->info('Operator permissions assigned.');
        }

        // Ensure roles.view/manage are assigned to appropriate roles
        if ($roles->has('admin')) {
            $admin = $roles->get('admin');
            $extra = Permission::whereIn('slug', ['roles.view', 'roles.manage'])->pluck('id');
            $admin->permissions()->syncWithoutDetaching($extra);
        }

        $this->call(CoordinatorRoleSeeder::class);

        $this->command->info('Role permissions seeded successfully.');
    }
}
