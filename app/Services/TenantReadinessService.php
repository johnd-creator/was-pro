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

        $existingTables = collect(
            DB::connection()->select(
                "SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE'",
                [$schemaName],
                false
            )
        )->pluck('table_name')->all();

        $missingTables = array_values(array_diff(self::REQUIRED_TABLES, $existingTables));

        if ($missingTables !== []) {
            return [
                'status' => self::STATUS_SCHEMA_NOT_READY,
                'label' => 'Skema belum siap',
                'schema_exists' => true,
                'missing_tables' => $missingTables,
                'counts' => [],
                'issues' => ['Tabel wajib belum lengkap: '.implode(', ', $missingTables).'.'],
            ];
        }

        $counts = $this->tenantService->withRestoredSchema(function () use ($schemaName): array {
            $this->tenantService->switchToSchema($schemaName);
            $result = [];

            foreach (self::REQUIRED_TABLES as $table) {
                $quotedSchema = '"'.str_replace('"', '""', $schemaName).'"';
                $quotedTable = '"'.str_replace('"', '""', $table).'"';
                $row = DB::connection()->selectOne(
                    "SELECT COUNT(*) AS aggregate FROM {$quotedSchema}.{$quotedTable}",
                    [],
                    false
                );
                $result[$table] = (int) ($row->aggregate ?? 0);
            }

            return $result;
        });

        $masterTables = [
            'waste_categories',
            'waste_characteristics',
            'waste_types',
            'waste_sources',
            'faba_internal_destinations',
            'faba_purposes',
        ];

        $hasAnyMasterData = collect($masterTables)->contains(fn (string $table): bool => ($counts[$table] ?? 0) > 0);

        if (! $hasAnyMasterData) {
            return [
                'status' => self::STATUS_EMPTY,
                'label' => 'Tabel siap, data master masih kosong',
                'schema_exists' => true,
                'missing_tables' => [],
                'counts' => $counts,
                'issues' => ['Belum ada data master awal. Pasang paket awal atau tambahkan master secara manual.'],
            ];
        }

        $issues = [];
        if (($counts['waste_categories'] ?? 0) === 0) {
            $issues[] = 'Kategori limbah belum tersedia.';
        }
        if (($counts['waste_types'] ?? 0) === 0) {
            $issues[] = 'Jenis limbah belum tersedia.';
        }
        if (($counts['waste_sources'] ?? 0) === 0) {
            $issues[] = 'Sumber limbah belum tersedia.';
        }

        if ($issues !== []) {
            return [
                'status' => self::STATUS_INCOMPLETE_REFERENCES,
                'label' => 'Referensi belum lengkap',
                'schema_exists' => true,
                'missing_tables' => [],
                'counts' => $counts,
                'issues' => $issues,
            ];
        }

        return [
            'status' => self::STATUS_READY,
            'label' => 'Siap beroperasi',
            'schema_exists' => true,
            'missing_tables' => [],
            'counts' => $counts,
            'issues' => [],
        ];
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
