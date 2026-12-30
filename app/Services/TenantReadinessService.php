<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Checks whether a tenant organization's PostgreSQL schema is ready for
 * operational use without falling back to the public schema.
 */
class TenantReadinessService
{
    public const STATUS_SCHEMA_NOT_READY = 'schema_not_ready';

    public const STATUS_EMPTY = 'empty';

    public const STATUS_INCOMPLETE_REFERENCES = 'incomplete_references';

    public const STATUS_READY = 'ready';

    /**
     * Tables that must exist in the tenant schema before it can operate.
     *
     * @var list<string>
     */
    public const REQUIRED_TABLES = [
        'waste_categories',
        'waste_characteristics',
        'waste_types',
        'waste_sources',
        'vendors',
        'waste_records',
        'faba_internal_destinations',
        'faba_purposes',
    ];

    public function __construct(
        protected TenantService $tenantService
    ) {}

    /**
     * Inspect the target organization's schema explicitly by table_schema.
     * Never writes or inserts any data.
     *
     * @return array{
     *     status: string,
     *     label: string,
     *     schema_exists: bool,
     *     missing_tables: list<string>,
     *     counts: array<string, int>,
     *     processes?: array<string, string|null>,
     *     issues: list<string>
     * }
     */
    public function check(Organization $organization): array
    {
        $schemaName = $organization->schema_name;

        if (! $schemaName || ! $this->tenantService->schemaExists($schemaName)) {
            return [
                'status' => self::STATUS_SCHEMA_NOT_READY,
                'label' => 'Skema belum siap',
                'schema_exists' => false,
                'missing_tables' => self::REQUIRED_TABLES,
                'counts' => [],
                'issues' => ['Skema database organisasi belum tersedia.'],
            ];
        }

        $columns = collect(DB::select('select c.relname as table_name,a.attname as column_name from pg_catalog.pg_class c join pg_catalog.pg_namespace n on n.oid=c.relnamespace join pg_catalog.pg_attribute a on a.attrelid=c.oid where n.nspname=? and c.relkind in (\'r\',\'p\') and a.attnum>0 and not a.attisdropped', [$schemaName]))->groupBy('table_name');
        $existingTables = $columns->keys()->all();
        $missing = array_values(array_diff(self::REQUIRED_TABLES, $existingTables));
        $schema = '"'.str_replace('"', '""', $schemaName).'".';
        $checks = [];
        foreach (array_intersect(self::REQUIRED_TABLES, $existingTables) as $table) {
            if ($table === 'waste_records') {
                continue;
            }
            $where = str_starts_with($table, 'faba_') ? 'true' : 'deleted_at is null';
            $checks[] = "exists(select 1 from {$schema}{$table} where $where) as any_$table";
            $checks[] = "exists(select 1 from {$schema}{$table} where $where and is_active) as $table";
        }
        if (isset($columns['waste_types'],$columns['waste_categories'])) {
            $checks[] = "exists(select 1 from {$schema}waste_types t join {$schema}waste_categories c on t.category_id=c.id where t.is_active and c.is_active and t.deleted_at is null and c.deleted_at is null) as valid_type";
        }
        $vendorFields = isset($columns['vendors']) ? $columns['vendors']->pluck('column_name')->all() : [];
        $day = app(HaulingPlans::class)->actualDateLimit();
        if (isset($columns['vendor_agreements']) && ! array_diff(['is_transporter', 'is_processor', 'is_utilizer', 'license_expiry_date'], $vendorFields)) {
            $checks[] = "exists(select 1 from {$schema}vendor_agreements a join {$schema}vendors t on a.transporter_vendor_id=t.id join {$schema}vendors r on a.receiver_vendor_id=r.id
                where t.is_transporter and (r.is_utilizer or r.is_processor) and t.is_active and r.is_active and t.deleted_at is null and r.deleted_at is null
                and (t.license_expiry_date is null or t.license_expiry_date>='$day') and (r.license_expiry_date is null or r.license_expiry_date>='$day')
                and a.document_status='recorded' and '$day' between a.valid_from and a.valid_until) as agreement";
            $checks[] = "exists(select 1 from {$schema}vendor_agreements where document_status='recorded' and valid_until<'$day') as expired";
        }
        if (isset($columns['faba_monthly_approvals'])) {
            $checks[] = "exists(select 1 from {$schema}faba_monthly_approvals where year=".((int) substr($day, 0, 4)).' and month='.((int) substr($day, 5, 2))." and status in ('submitted','approved')) as locked";
        }
        $flags = $checks ? (array) DB::selectOne('select '.implode(',', $checks)) : [];
        $reference = function (string $table, string $label) use ($flags, $columns): ?string {
            if (! isset($columns[$table])) {
                return "Tabel $label belum tersedia. Hubungi Admin.";
            }
            if ($flags[$table]) {
                return null;
            }

            return $flags['any_'.$table] ? "Semua $label nonaktif." : "Belum ada $label.";
        };
        $issues = array_values(array_filter([
            $reference('waste_categories', 'kategori limbah'),
            $reference('waste_types', 'jenis limbah') ?? (empty($flags['valid_type']) ? 'Jenis belum terhubung ke kategori aktif.' : null),
            $reference('waste_sources', 'sumber limbah'),
        ]));
        $technical = 'Tabel belum lengkap. Hubungi Admin.';
        $production = isset($columns['faba_movements'],$columns['faba_monthly_approvals']) ? (! empty($flags['locked']) ? 'Periode '.\Carbon\CarbonImmutable::parse($day)->locale('id')->translatedFormat('F Y').' terkunci.' : null) : $technical;
        $vendor = $reference('vendors', 'vendor');
        $processes = [
            'B3 · Pencatatan' => isset($columns['waste_records']) ? ($issues ? implode(' ', $issues).' Sumber bersifat opsional.' : null) : $technical,
            'Mitra · Pengangkutan' => ! isset($columns['waste_haulings']) ? $technical : ($vendor ?? (! isset($flags['agreement']) ? $technical : ($flags['agreement'] ? null : ($flags['expired'] ? 'Ada perjanjian kedaluwarsa. ' : '').'Periksa peran, izin dan masa perjanjian mitra.'))),
            'FABA · Produksi' => $production,
            'FABA · Pemanfaatan internal' => $production ?? $reference('faba_internal_destinations', 'tujuan internal'),
            'FABA · Pemanfaatan eksternal' => $production ?? $vendor,
            'FABA · Peruntukan opsional' => $reference('faba_purposes', 'peruntukan'),
            'Paket awal' => ! $missing && isset($columns['master_package_entries']) ? null : $technical,
        ];
        $empty = ! collect($flags)->contains(fn ($flag, $key) => str_starts_with($key, 'any_') && $flag);
        $status = $missing ? self::STATUS_SCHEMA_NOT_READY : ($empty ? self::STATUS_EMPTY : ($issues ? self::STATUS_INCOMPLETE_REFERENCES : self::STATUS_READY));
        $label = match ($status) {
            self::STATUS_SCHEMA_NOT_READY => 'Skema belum siap',
            self::STATUS_EMPTY => 'Data master kosong',
            self::STATUS_READY => 'Referensi B3 siap',
            default => 'Referensi B3 belum lengkap',
        };

        return compact('status', 'label', 'issues', 'processes') + ['schema_exists' => true, 'missing_tables' => $missing, 'counts' => []];
    }

    /**
     * Execute work inside a verified, active tenant context and always
     * restore the previous schema afterwards (including on exception).
     */
    public function runInVerifiedContext(Organization $organization, callable $callback): mixed
    {
        if (! $organization->is_active) {
            throw new RuntimeException('Organisasi tidak aktif.');
        }

        if (! $organization->schema_name || ! $this->tenantService->schemaExists($organization->schema_name)) {
            throw new RuntimeException('Skema organisasi belum siap.');
        }

        return $this->tenantService->withRestoredSchema(function () use ($organization, $callback): mixed {
            $this->tenantService->switchToSchema($organization->schema_name);

            return $callback($organization);
        });
    }

    /**
     * Build a cache key scoped to both organization and actor permission set.
     */
    public function lookupCacheKey(Organization $organization, User $user, string $scope): string
    {
        $permissions = $user->isSuperAdmin()
            ? ['*']
            : ($user->role?->is_active ? $user->role->permissions()->pluck('slug')->sort()->values()->all() : []);

        $permissionHash = substr(hash('sha256', implode('|', $permissions)), 0, 12);

        return sprintf('tenant:%s:perm:%s:lookup:%s', $organization->id, $permissionHash, $scope);
    }
}
