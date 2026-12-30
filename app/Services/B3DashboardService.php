<?php

namespace App\Services;

use App\Models\User;
use App\Models\WasteRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class B3DashboardService
{
    public function __construct(private WasteBalanceService $balance) {}

    public function dashboard(User $user, string $start, string $end, int $attentionPage = 1): array
    {
        $base = WasteRecord::query()
            ->when(! $user->hasPermission('waste_records.view_all'), fn (Builder $query) => $query->byUser($user->id));
        $period = (clone $base)->whereBetween('date', [$start, $end]);
        $report = $this->balance->report($user, $start, $end);
        $remaining = (clone $base)->approved()->whereDate('date', '<=', $end)
            ->with(['wasteType:id,name,code', 'createdBy:id,name', 'haulings' => fn ($query) => $query->approved()->whereDate('hauling_date', '<=', $end)])
            ->get()->map(function (WasteRecord $record) use ($end): ?array {
                $hauled = $record->haulings->where('unit', $record->unit)->sum(fn ($hauling): int => (int) round((float) $hauling->quantity * 100));
                $quantity = (int) round((float) $record->quantity * 100) - $hauled;
                if ($quantity <= 0) {
                    return null;
                }

                $days = $record->expiry_date ? (int) CarbonImmutable::parse($end)->diffInDays($record->expiry_date, false) : null;

                return [
                    'id' => $record->id, 'record_number' => $record->record_number,
                    'waste_type' => $record->wasteType?->name ?? 'Jenis tidak tersedia',
                    'quantity' => $quantity / 100, 'unit' => $record->unit,
                    'expiry_date' => $record->expiry_date?->toDateString(), 'days_remaining' => $days,
                    'urgency' => $days === null ? 'unknown' : ($days < 0 ? 'expired' : ($days <= 7 ? 'soon' : 'normal')),
                    'input_by' => $record->createdBy?->name ?? 'Pengguna tidak tersedia',
                ];
            })->filter()->values();
        $attention = $remaining->whereIn('urgency', ['expired', 'soon', 'unknown'])
            ->sortBy([
                fn (array $a, array $b): int => (['expired' => 0, 'soon' => 1, 'unknown' => 2][$a['urgency']]) <=> (['expired' => 0, 'soon' => 1, 'unknown' => 2][$b['urgency']]),
                fn (array $a, array $b): int => ($a['days_remaining'] ?? PHP_INT_MAX) <=> ($b['days_remaining'] ?? PHP_INT_MAX),
                fn (array $a, array $b): int => strcmp($a['id'], $b['id']),
            ])->values();
        $perPage = 5;
        $total = $attention->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = min(max(1, $attentionPage), $lastPage);
        $offset = ($currentPage - 1) * $perPage;

        return [
            'geoStats' => app(GeoService::class)->stats(clone $period), 'analysis' => app(DashboardAnalysis::class)->b3($user, $start, $end), 'report' => $report,
            'stats' => [
                'period_records' => (clone $period)->count(),
                'pending_records' => (clone $period)->pendingApproval()->count(),
                'remaining_records' => $remaining->count(),
                'expired_records' => $remaining->where('urgency', 'expired')->count(),
                'soon_records' => $remaining->where('urgency', 'soon')->count(),
                'unknown_expiry_records' => $remaining->where('urgency', 'unknown')->count(),
                'attention_count' => $attention->count(),
                'anomaly_count' => collect($report['rows'])->sum('anomaly_count'),
            ],
            'attention' => $attention->slice($offset, $perPage)->values()->all(),
            'attentionPagination' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total > 0 ? $offset + 1 : null,
                'to' => $total > 0 ? min($offset + $perPage, $total) : null,
            ],
            'recentRecords' => (clone $period)->with(['wasteType:id,name', 'createdBy:id,name'])
                ->orderByDesc('date')->orderByDesc('created_at')->limit(8)->get()
                ->map(fn (WasteRecord $record): array => [
                    'id' => $record->id, 'record_number' => $record->record_number,
                    'date' => $record->date->toDateString(), 'waste_type' => $record->wasteType?->name ?? 'Jenis tidak tersedia',
                    'quantity' => (float) $record->quantity, 'unit' => $record->unit, 'status' => $record->status,
                    'input_by' => $record->createdBy?->name ?? 'Pengguna tidak tersedia',
                ])->all(),
        ];
    }
}
