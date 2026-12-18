<?php

namespace App\Http\Controllers\WasteManagement;

use App\Http\Controllers\Controller;
use App\Http\Requests\WasteManagement\OperationalAuditRequest;
use App\Services\OperationalAuditViewer;
use Inertia\Inertia;
use Inertia\Response;

class OperationalAuditController extends Controller
{
    public function index(OperationalAuditRequest $request, OperationalAuditViewer $viewer): Response|\Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        $filters = $request->safe()->except('page');
        $query = $viewer->query($request->user());
        foreach (['module', 'action', 'reference_id', 'actor_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (! empty($filters['from'])) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }
        if (! empty($filters['to'])) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }
        if (! empty($filters['actor'])) {
            $name = '%'.$filters['actor'].'%';
            $query->where(fn ($rows) => $rows->where('details->actor_name', 'ilike', $name)
                ->orWhere(fn ($legacy) => $legacy->whereNull('details->actor_name')->whereHas('actor', fn ($actors) => $actors->where('name', 'ilike', $name))));
        }
        foreach (['previous' => 'before', 'status' => 'after'] as $filter => $side) {
            if (! empty($filters[$filter])) {
                $query->where("details->{$side}->status", $filters[$filter]);
            }
        }
        if (! empty($filters['number'])) {
            $query->where(function ($rows) use ($filters): void {
                foreach (['record_number', 'hauling_number', 'group_number'] as $key) {
                    $rows->orWhere("details->after->{$key}", 'ilike', '%'.$filters['number'].'%');
                }
            });
        }
        if ($request->boolean('export')) {
            abort_unless($request->user()->is_super_admin, 403);

            return \Maatwebsite\Excel\Facades\Excel::download(new \App\Services\ActivityExport($query->latest()), 'aktivitas-b3.xlsx');
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(25);

        return Inertia::render('waste-management/audit/Index', ['canExport' => (bool) $request->user()->is_super_admin, 'entries' => collect($page->items())->map(fn ($log) => $viewer->serialize($log))->values(), 'page' => $page->currentPage(), 'hasMore' => $page->hasMorePages(), 'total' => $page->total(), 'filters' => $filters]);
    }
}
