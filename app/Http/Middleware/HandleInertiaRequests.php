<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        Inertia::encryptHistory($user !== null);
        if ($request->hasSession() && $request->isMethod('GET')) {
            $identity = $user ? $user->id.'|'.$user->organization_id : 'guest';
            if ($request->session()->get('inertia.identity') !== $identity) {
                Inertia::clearHistory();
                $request->session()->put('inertia.identity', $identity);
            }
        }
        $response = parent::handle($request, $next);
        if ($request->routeIs('waste-management.records.index')) {
            $response->setVary('X-Waspro-Records-Contract', false);
        }
        if ($request->routeIs('waste-management.haulings.index')) {
            $response->setVary('X-Waspro-Backlog-Contract', false);
        }

        if ($response->isRedirect() && $request->session()->has('success') && $request->routeIs('waste-management.*.approve', 'waste-management.*.reject', 'waste-management.hauling-plans.schedule')) {
            parse_str((string) parse_url($request->headers->get('referer', ''), PHP_URL_QUERY), $from);
            if (in_array($from['review'] ?? null, ['all', 'b3', 'hauling', 'faba'], true)) {
                $context = ['review' => $from['review'], 'review_page' => max(1, (int) ($from['review_page'] ?? 1))];
                if (is_string($from['report'] ?? null) && preg_match('/^\d{4}-(0[1-9]|1[012])$/D', $from['report'])) {
                    $context['month'] = $from['report'];
                }
                $request->session()->flash('reviewed', true);
                $response->headers->set('Location', route('dashboard', $context).'#decisions');
            }
        }

        return $response;
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        // Prepare user data for frontend with permissions
        $userData = null;
        if ($user) {
            $user->load('role.permissions');

            $userData = [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'is_super_admin' => $user->is_super_admin,
                'organization_id' => $user->organization_id,
                'role_id' => $user->role_id,
                'role_name' => $user->is_super_admin ? 'Super Admin' : $user->role?->name,
                'role_slug' => $user->is_super_admin ? 'super_admin' : $user->role?->slug,
                'email_verified_at' => $user->email_verified_at,
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
                'permissions' => $user->is_super_admin
                    ? \App\Models\Permission::pluck('slug')->toArray()
                    : ($user->role?->is_active ? $user->role->permissions->pluck('slug')->toArray() : []),
            ];
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'notificationSummary' => fn (): array => app(\App\Services\OperationalAlerts::class)->forRequest($request)['summary'],
            'notificationContext' => fn (): array => app(\App\Services\OperationalAlerts::class)->forRequest($request)['context'],
            'operationalAlerts' => fn (): array => app(\App\Services\OperationalAlerts::class)->forRequest($request)['alerts'],
            'hauling_plans_available' => fn (): bool => app(\App\Services\HaulingPlans::class)->enabled(),
            'hauling_plans_enabled' => fn (): bool => app(\App\Services\HaulingPlans::class)->enabled(),
            'operational_inbox_available' => fn (): bool => app(\App\Services\OperationalInbox::class)->available(),
            'auth' => [
                'user' => $userData,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'organizationContext' => fn (): array => [
                'organization' => ($organization = $request->attributes->get(UseOrganizationContext::ATTRIBUTE))
                    ? ['id' => $organization->id, 'name' => $organization->name, 'code' => $organization->code]
                    : null,
                'can_select' => $user?->isSuperAdmin() ?? false,
                'is_global' => ($user?->isSuperAdmin() ?? false) && $request->routeIs('admin.*'),
                'choices' => $user?->isSuperAdmin()
                    ? \App\Models\Organization::active()->orderBy('name')->get(['id', 'name', 'code'])->toArray()
                    : [],
            ],
        ];
    }
}
