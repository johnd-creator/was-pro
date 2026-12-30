<?php

namespace App\Http\Controllers\WasteManagement;

use App\Http\Controllers\Controller;
use App\Http\Requests\WasteManagement\PlanHandoverRequest;
use App\Services\PlanHandover;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class WorkdayController extends Controller
{
    public function insights(\App\Http\Requests\WasteManagement\InsightsRequest $request, \App\Services\OperationalInsights $service): \Symfony\Component\HttpFoundation\Response
    {
        $export = $request->boolean('export');
        $data = $service->report($request->validated(), $request->user(), $export);
        if ($export) {
            return response()->streamDownload(function () use ($data): void {
                $file = fopen('php://output', 'w');
                fputcsv($file, ['Catatan', 'Tanggal rencana', 'Satuan', 'Rencana', 'Disetujui', 'Menunggu', 'Sisa', 'Realisasi terakhir', 'Tepat waktu', 'Terlambat'], ',', '"', '');
                foreach ($data as $row) {
                    $cells = [$row['number'], $row['date'], $row['unit'], $row['quantity'], $row['approved'], $row['pending'], $row['remaining'], $row['last'], $row['onTime'] ? 'Ya' : 'Tidak', $row['late'] ? 'Ya' : 'Tidak'];
                    fputcsv($file, array_map(fn ($value) => preg_match('/^\s*[=+@-]/u', (string) $value) ? "'".$value : $value, $cells), ',', '"', '');
                }
                fclose($file);
            }, 'ketepatan-angkut.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return $request->is('api/*') ? response()->json(['success' => true, 'data' => $data]) : \Inertia\Inertia::render('waste-management/Insights', $data)->toResponse($request);
    }

    public function readiness(\Illuminate\Http\Request $request, \App\Services\TenantReadinessService $service): \Inertia\Response
    {
        $user = $request->user();
        $org = app(\App\Services\OperationalInbox::class)->organization();
        abort_unless($org && $org->id === $user->organization_id && ! $user->isSuperAdmin() && ($user->hasRole('supervisor') || $user->hasRole('coordinator')), 403);

        return \Inertia\Inertia::render('waste-management/Readiness', ['organizationName' => $org->name, 'readiness' => $service->check($org)]);
    }

    public function handover(PlanHandoverRequest $request, string $plan, PlanHandover $service): RedirectResponse|JsonResponse
    {
        $service->change($request->user(), $plan, $request->validated());

        return $request->is('api/*') ? response()->json(['success' => true, 'message' => 'Petugas diperbarui.', 'data' => $service->states($request->user(), [$plan])[$plan]]) : back()->with('success', 'Petugas diperbarui.');
    }
}
