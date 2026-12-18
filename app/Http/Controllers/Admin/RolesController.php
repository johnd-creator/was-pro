<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class RolesController extends Controller
{
    /**
     * Display roles and permissions.
     */
    public function index(): Response|JsonResponse
    {
        $roles = Role::with(['permissions:id,slug'])->orderByDesc('level')->orderBy('name')->get();
        $permissions = Permission::orderBy('module')->orderBy('name')->get();

        if (request()->expectsJson() || request()->wantsJson() || app()->runningUnitTests()) {
            return response()->json([
                'roles' => $roles,
                'permissions' => $permissions,
                'activity' => \App\Models\AdministrationEvent::recent(),
                'can_manage' => request()->user()?->isSuperAdmin() ?? false,
            ]);
        }

        return Inertia::render('admin/Roles', [
            'roles' => $roles,
            'permissions' => $permissions,
            'activity' => \App\Models\AdministrationEvent::recent(),
            'can_manage' => request()->user()?->isSuperAdmin() ?? false,
        ]);
    }

    /**
     * Update role permissions.
     */
    public function update(Role $role): SymfonyResponse
    {
        abort_unless(request()->user()?->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat mengubah hak akses peran global.');

        $validated = request()->validate([
            'permissions' => ['array'],
            'permissions.*' => ['uuid', Rule::exists('permissions', 'id')],
        ]);

        $role->getConnection()->transaction(function () use ($role, $validated): void {
            $role->newQuery()->lockForUpdate()->findOrFail($role->id);
            $before = $role->permissions()->pluck('slug');
            $role->permissions()->sync($validated['permissions'] ?? []);
            $after = $role->permissions()->pluck('slug');
            \App\Models\AdministrationEvent::record($role, 'Hak akses diubah', ['ditambahkan' => $after->diff($before)->values(), 'dicabut' => $before->diff($after)->values()]);
        });

        if (request()->expectsJson() || request()->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return Redirect::route('admin.roles.index')
            ->with('success', 'Role permissions updated successfully.');
    }
}
