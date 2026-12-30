<?php

namespace App\Http\Middleware;

use App\Services\TenantService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetTenantSchema
{
    /**
     * Create a new middleware instance.
     */
    public function __construct(
        protected TenantService $tenantService
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Only set tenant schema if user is authenticated and has an organization
        $user = Auth::user();

        if ($user && $user->organization_id && ($request->is('api/*') || ! $user->isSuperAdmin())) {
            $organization = $user->organization;
            $schemaMissing = ! $organization || ! $this->tenantService->schemaExists($organization->schema_name);

            // Empty, inactive or unready organizations must never expose tenant data.
            if ($schemaMissing || ! $organization->is_active) {
                $this->tenantService->switchToPublic();

                if ($request->is('api/*')) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Data organisasi belum siap. Hubungi administrator.',
                        'error_code' => 'TENANT_NOT_READY',
                        'errors' => [],
                    ], 503);
                }

                if ($schemaMissing) {
                    abort(503, 'Data organisasi belum siap. Hubungi administrator.');
                }

                // Inactive organization on web: defer to the organization context middleware.
                return $next($request);
            }

            $this->tenantService->switchToSchema($organization->schema_name);
        } elseif ($user && $request->is('api/*')) {
            // Authenticated API users without an organization have no operational scope.
            $this->tenantService->switchToPublic();

            return response()->json([
                'success' => false,
                'message' => 'Data organisasi belum siap. Hubungi administrator.',
                'error_code' => 'TENANT_NOT_READY',
                'errors' => [],
            ], 503);
        } else {
            // Switch to public schema for guests or super admins without organization
            $this->tenantService->switchToPublic();
        }

        return $next($request);
    }
}
