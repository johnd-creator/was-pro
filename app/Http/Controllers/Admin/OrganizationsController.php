<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InstallStarterPackageRequest;
use App\Http\Requests\Admin\StoreOrganizationRequest;
use App\Models\AdministrationEvent;
use App\Models\Organization;
use App\Services\MasterStarterPackageInstaller;
use App\Services\TenantReadinessService;
use App\Services\TenantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OrganizationsController extends Controller
{
    public function __construct(
        protected TenantService $tenantService,
        protected TenantReadinessService $readinessService,
        protected MasterStarterPackageInstaller $starterPackageInstaller
    ) {}

    /**
     * Display a listing of organizations.
     */
    public function index(): Response
    {
        $page = Organization::orderBy('name')->orderBy('id')->paginate(10);
        $organizations = $page->getCollection()->map(function (Organization $organization): array {
            return [
                ...$organization->toArray(),
                'readiness' => $this->readinessService->check($organization),
            ];
        });

        return Inertia::render('admin/Organizations', [
            'organizations' => $organizations,
            'pagination' => ['total' => $page->total(), 'active' => Organization::where('is_active', true)->count(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'previous' => $page->previousPageUrl(), 'next' => $page->nextPageUrl()],
        ]);
    }

    /**
     * Preview what the starter master package would do for an organization.
     */
    public function previewStarterPackage(Organization $organization): JsonResponse
    {
        try {
            $preview = $this->starterPackageInstaller->preview($organization);

            return response()->json([
                'organization' => [
                    'id' => $organization->id,
                    'name' => $organization->name,
                    'code' => $organization->code,
                ],
                'preview' => $preview,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Pratinjau paket awal belum dapat dijalankan. Pastikan skema organisasi siap.',
            ], 422);
        }
    }

    /**
     * Install approved starter master package entries into the selected organization.
     */
    public function installStarterPackage(InstallStarterPackageRequest $request, Organization $organization): RedirectResponse
    {
        try {
            $result = $this->starterPackageInstaller->install($organization, $request->user()?->id);
        } catch (Throwable $exception) {
            report($exception);

            return Redirect::back()
                ->with('error', 'Pemasangan paket awal gagal dan seluruh perubahan dibatalkan.');
        }

        return Redirect::route('admin.organizations.index')
            ->with('success', sprintf(
                'Paket awal (%s) selesai untuk %s: %d baru dipasang, %d sudah terhubung, %d konflik, %d dilewati.',
                $result['version'],
                $organization->name,
                $result['installed'],
                $result['summary'][MasterStarterPackageInstaller::STATUS_LINKED],
                $result['summary'][MasterStarterPackageInstaller::STATUS_CONFLICT],
                $result['summary'][MasterStarterPackageInstaller::STATUS_SKIPPED],
            ));
    }

    /**
     * Store a newly created organization.
     */
    public function store(StoreOrganizationRequest $request): RedirectResponse
    {
        try {
            (new Organization)->getConnection()->transaction(function () use ($request): void {
                $validated = $request->validated();
                $installStarter = (bool) ($validated['install_starter_package'] ?? false);
                unset($validated['install_starter_package']);

                $organization = $this->tenantService->provisionOrganization(
                    [
                        ...$validated,
                        'created_by' => $request->user()->id,
                        'updated_by' => $request->user()->id,
                    ],
                    installStarterPackage: $installStarter,
                    actorId: $request->user()->id,
                );
                AdministrationEvent::record($organization, 'Organisasi dibuat', [
                    'install_starter_package' => $installStarter,
                ]);
            });
        } catch (Throwable $exception) {
            report($exception);

            return Redirect::back()->withInput()
                ->with('error', 'Organisasi belum dapat disiapkan. Silakan coba lagi atau hubungi administrator.');
        }

        return Redirect::route('admin.organizations.index')
            ->with('success', 'Organisasi berhasil dibuat dan disiapkan.');
    }

    /**
     * Update the specified organization.
     */
    public function update(Organization $organization): RedirectResponse
    {
        $validated = request()->validate([
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:50|unique:organizations,code,'.$organization->id,
            'description' => 'nullable|string',
            'address' => 'nullable|string',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'is_active' => 'boolean',
        ]);

        $organization->getConnection()->transaction(function () use ($organization, $validated): void {
            $fields = ['name', 'code', 'is_active'];
            $before = $organization->only($fields);
            $organization->update([
                'name' => $validated['name'],
                'code' => $validated['code'],
                'description' => $validated['description'] ?? null,
                'address' => $validated['address'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $validated['email'] ?? null,
                'is_active' => $validated['is_active'] ?? true,
                'updated_by' => auth()->id(),
            ]);

            AdministrationEvent::record($organization, 'Organisasi diubah', ['sebelum' => $before, 'sesudah' => $organization->only($fields)]);
        });

        return Redirect::route('admin.organizations.index')
            ->with('success', 'Organization updated successfully.');
    }

    /**
     * Remove the specified organization.
     */
    public function destroy(Organization $organization): RedirectResponse
    {
        // Check if organization has users
        if ($organization->users()->count() > 0) {
            return Redirect::back()
                ->with('error', 'Cannot delete organization with users. Please reassign or delete users first.');
        }

        $schemaName = $organization->schema_name;

        $organization->getConnection()->transaction(function () use ($organization): void {
            $organization->delete();
            AdministrationEvent::record($organization, 'Organisasi dihapus');
        });

        // Drop the schema
        $this->tenantService->dropSchema($schemaName);

        return Redirect::route('admin.organizations.index')
            ->with('success', 'Organization deleted successfully.');
    }
}
