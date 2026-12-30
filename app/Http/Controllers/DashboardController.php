<?php

namespace App\Http\Controllers;

use App\Http\Middleware\UseOrganizationContext;
use App\Http\Requests\DashboardFilterRequest;
use App\Models\Organization;
use App\Services\UnifiedDashboardService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display the unified application dashboard.
     */
    public function __invoke(DashboardFilterRequest $request, UnifiedDashboardService $dashboardService): Response|RedirectResponse
    {
        $user = $request->user();
        $selectedOrganization = $this->resolveSelectedOrganization($request);

        if (! $user->canAccessOrganization($selectedOrganization->id)) {
            abort(403);
        }

        $data = $dashboardService->getUnifiedData(
            $selectedOrganization,
            $request->validated('month')
        );

        return Inertia::render('Dashboard', [
            // Waste Management Data
            'handover' => app(\App\Services\PlanHandover::class)->panel($user),
            'decisions' => app(\App\Services\DecisionQueue::class)->summary($user, $request->validated()),
            'reviewed' => (bool) $request->session()->get('reviewed'),
            'canCreatePlan' => app(\App\Services\HaulingPlans::class)->canManage($user),
            'focusQueue' => (bool) $request->session()->get('focusQueue'),
            'workQueue' => app(\App\Services\DailyWorkQueue::class)->summary($user, $request->validated('queue', 'revision'), $request->integer('queue_page', 1), $request->has('queue') ? 20 : 5),
            'dailyPlans' => $data['dailyPlans'] ?? [],
            'stats' => $data['waste_stats'],
            'recentActivities' => $data['recent_activities'],
            'pendingApprovals' => $data['pending_approvals'],
            'tasks' => $data['tasks'],
            'wasteHaulingStatusDistribution' => $data['waste_hauling_status_distribution'],
            'wasteBacklogUrgencyDistribution' => $data['waste_backlog_urgency_distribution'],

            // FABA Data (AK-02: omitted entirely for users without faba_dashboard.view)
            'fabaStats' => $data['faba_stats'] ?? null,
            'fabaHeroStats' => $data['faba_hero_stats'] ?? null,
            'fabaChart' => $data['faba_chart'] ?? [],
            'fabaMaterialBalanceDistribution' => $data['faba_material_balance_distribution'] ?? [],
            'fabaUtilizationDistribution' => $data['faba_utilization_distribution'] ?? [],
            'fabaPendingApprovals' => $data['faba_pending'] ?? [],
            'fabaWarnings' => $data['faba_warnings'] ?? [],
            'latestFabaPeriod' => $data['faba_latest'] ?? null,
            'topVendors' => collect($data['top_vendors'] ?? [])
                ->sortByDesc('total_quantity')
                ->take(5)
                ->values(),

            // New Chart Data
            'wasteChart' => $data['waste_chart'],

            // Notifications & Header
            'organizationName' => $data['header']['organization_name'],
            'notificationCount' => $data['notification_summary']['total_count'],
            'headerRiskLabel' => $data['header']['risk_label'],
            'headerRiskTone' => $data['header']['risk_tone'],
            'notificationSummary' => $data['notification_summary'],
            'header' => $data['header'],
            'taskContext' => $data['header']['user']['role'] === 'operator' ? 'operator' : 'approver',
            'filters' => $data['filters'],
            'availableMonths' => $data['available_months'],
            'availableOrganizations' => $user->isSuperAdmin()
                ? Organization::query()
                    ->active()
                    ->orderBy('name')
                    ->get(['id', 'name', 'code'])
                    ->map(fn (Organization $organization): array => [
                        'id' => $organization->id,
                        'name' => $organization->name,
                        'code' => $organization->code,
                    ])
                    ->values()
                    ->all()
                : [],

            // NEW: Tab system props
            'wasteTasks' => $data['waste_tasks'],
            'fabaTasks' => $data['faba_tasks'],
            'haulingAttentionTasks' => $data['hauling_attention_tasks'],
            'wastePendingCount' => $data['waste_pending_count'],
            'fabaPendingCount' => $data['faba_pending_count'],
            'haulingAttentionCount' => $data['hauling_attention_count'],
        ]);
    }

    private function resolveSelectedOrganization(DashboardFilterRequest $request): Organization
    {
        $organization = $request->attributes->get(UseOrganizationContext::ATTRIBUTE);

        return $organization instanceof Organization ? $organization : abort(403);
    }
}
