<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class ActivityExport extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping
{
    public function __construct(private Builder $rows) {}

    public function query(): Builder
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['Waktu', 'Pelaku', 'Peran', 'Modul', 'Referensi', 'Aksi', 'Sebelum', 'Sesudah', 'Alasan'];
    }

    public function map($row): array
    {
        $data = app(\App\Services\OperationalAuditViewer::class)->serialize($row);
        $after = $data['after'];

        return [$data['occurred_at'], $data['actor_name'] ?? 'Pelaku tidak tercatat', $data['actor_role'], $row->module,
            $after['group_number'] ?? $after['record_number'] ?? $after['hauling_number'] ?? $row->reference_id, $row->action,
            $data['before']['status'] ?? '', $after['status'] ?? '', $after['rejection_reason'] ?? $after['closure_reason'] ?? $after['reschedule_reason'] ?? ''];
    }
}
