<?php

namespace App\Services;

use App\Models\AdministrationEvent;
use App\Models\FabaInternalDestination;
use App\Models\FabaPurpose;
use App\Models\Organization;
use App\Models\WasteCategory;
use App\Models\WasteCharacteristic;
use App\Models\WasteSource;
use App\Models\WasteType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Installs a versioned starter master package into a single tenant schema
 * without touching other tenants, templates, or already-customized local rows.
 */
class MasterStarterPackageInstaller
{
    public const STATUS_NEW = 'baru';

    public const STATUS_LINKED = 'sudah_terhubung';

    public const STATUS_CONFLICT = 'konflik';

    public const STATUS_SKIPPED = 'dilewati';

    /** @var list<string> */
    private const ENTITY_ORDER = [
        'waste_category',
        'waste_characteristic',
        'waste_source',
        'waste_type',
        'faba_internal_destination',
        'faba_purpose',
    ];

    public function __construct(
        protected TenantService $tenantService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function defaultPackage(): array
    {
        return (array) config('master_starter_package');
    }

    /**
     * Validate structure, duplicate keys/codes/slugs, and parent references.
     *
     * @param  array<string, mixed>  $package
     */
    public function validateDefinition(array $package): void
    {
        if (empty($package['package_key']) || empty($package['version']) || ! isset($package['entries']) || ! is_array($package['entries'])) {
            throw new InvalidArgumentException('Definisi paket awal tidak valid.');
        }

        $entryKeys = [];
        $uniqueIdentifiers = [];
        $entriesByKey = [];

        foreach ($package['entries'] as $entry) {
            $key = $entry['entry_key'] ?? null;
            $type = $entry['entity_type'] ?? null;
            $data = $entry['data'] ?? null;

            if (! $key || ! $type || ! in_array($type, self::ENTITY_ORDER, true) || ! is_array($data)) {
                throw new InvalidArgumentException("Entri paket tidak valid: {$key}");
            }

            if (isset($entryKeys[$key])) {
                throw new InvalidArgumentException("Duplikasi kunci entri paket: {$key}");
            }
            $entryKeys[$key] = true;
            $entriesByKey[$key] = $entry;

            $identifier = $this->naturalKeyValue($type, $data);
            if ($identifier === null || $identifier === '') {
                throw new InvalidArgumentException("Identitas unik kosong untuk entri: {$key}");
            }

            $bucket = $type.'::'.mb_strtolower($identifier);
            if (isset($uniqueIdentifiers[$bucket])) {
                throw new InvalidArgumentException("Duplikasi identitas {$type} ({$identifier}) dalam paket.");
            }
            $uniqueIdentifiers[$bucket] = true;
        }

        foreach ($package['entries'] as $entry) {
            if (($entry['entity_type'] ?? null) !== 'waste_type') {
                continue;
            }

            $categoryKey = $entry['parent_category_key'] ?? null;
            if (! $categoryKey || ! isset($entriesByKey[$categoryKey]) || $entriesByKey[$categoryKey]['entity_type'] !== 'waste_category') {
                throw new InvalidArgumentException("Referensi kategori induk tidak valid untuk {$entry['entry_key']}.");
            }

            $characteristicKey = $entry['parent_characteristic_key'] ?? null;
            if ($characteristicKey !== null && (! isset($entriesByKey[$characteristicKey]) || $entriesByKey[$characteristicKey]['entity_type'] !== 'waste_characteristic')) {
                throw new InvalidArgumentException("Referensi karakteristik induk tidak valid untuk {$entry['entry_key']}.");
            }
        }
    }

    /**
     * Read-only preview of what installing the package would do for an organization.
     *
     * @param  array<string, mixed>|null  $package
     * @return array{
     *     package_key: string,
     *     version: string,
     *     summary: array<string, int>,
     *     items: list<array<string, mixed>>
     * }
     */
    public function preview(Organization $organization, ?array $package = null): array
    {
        $package ??= $this->defaultPackage();
        $this->validateDefinition($package);

        if (! $organization->schema_name || ! $this->tenantService->schemaExists($organization->schema_name)) {
            throw new RuntimeException('Skema organisasi belum siap.');
        }

        return $this->tenantService->withRestoredSchema(function () use ($organization, $package): array {
            $this->tenantService->switchToSchema($organization->schema_name);

            return $this->buildPlan($package)['preview'];
        });
    }

    /**
     * Install approved, non-conflicting entries inside a transaction with a
     * per-organization advisory lock. Never overwrites or reactivates local rows.
     *
     * @param  array<string, mixed>|null  $package
     * @return array{
     *     package_key: string,
     *     version: string,
     *     summary: array<string, int>,
     *     items: list<array<string, mixed>>
     * }
     */
    public function install(Organization $organization, ?string $actorId = null, ?array $package = null): array
    {
        $package ??= $this->defaultPackage();
        $this->validateDefinition($package);

        if (! $organization->schema_name || ! $this->tenantService->schemaExists($organization->schema_name)) {
            throw new RuntimeException('Skema organisasi belum siap.');
        }

        return $this->tenantService->withRestoredSchema(function () use ($organization, $actorId, $package): array {
            $connection = DB::connection();
            $schemaName = $organization->schema_name;

            $result = $connection->transaction(function () use ($connection, $organization, $schemaName, $actorId, $package): array {
                $this->tenantService->switchToSchema($schemaName);

                $lockKey = crc32('waspro:master_package:'.$organization->id);
                $connection->statement('SELECT pg_advisory_xact_lock(?)', [$lockKey]);

                $plan = $this->buildPlan($package);
                $resolvedIds = $plan['existing_map'];
                $now = now();
                $installed = 0;

                foreach ($plan['ordered_entries'] as $entry) {
                    $key = $entry['entry_key'];
                    if ($plan['statuses'][$key]['status'] !== self::STATUS_NEW) {
                        continue;
                    }

                    $localId = $this->insertEntry($entry, $resolvedIds, $actorId);
                    $resolvedIds[$key] = $localId;

                    DB::table('master_package_entries')->insert([
                        'id' => (string) Str::uuid(),
                        'package_key' => $package['package_key'],
                        'package_version' => $package['version'],
                        'entry_key' => $key,
                        'entity_type' => $entry['entity_type'],
                        'local_id' => $localId,
                        'applied_by' => $actorId,
                        'applied_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $installed++;
                }

                $preview = $plan['preview'];
                $preview['installed'] = $installed;

                $this->tenantService->switchToPublic();
                $auditActorId = auth()->id() ?? $actorId;
                if ($auditActorId !== null) {
                    $event = new AdministrationEvent;
                    $event->forceFill([
                        ...ActivityHistory::actor($auditActorId),
                        'actor_id' => $auditActorId,
                        'action' => 'Paket master awal dipasang',
                        'target_id' => $organization->getKey(),
                        'target_name' => $organization->name,
                        'changes' => [
                            'package_key' => $preview['package_key'],
                            'version' => $preview['version'],
                            'summary' => $preview['summary'],
                            'installed' => $preview['installed'],
                        ],
                    ])->save();
                }

                return $preview;
            });

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $package
     * @return array{
     *     ordered_entries: list<array<string, mixed>>,
     *     existing_map: array<string, string>,
     *     statuses: array<string, array<string, mixed>>,
     *     preview: array{package_key: string, version: string, summary: array<string, int>, items: list<array<string, mixed>>}
     * }
     */
    protected function buildPlan(array $package): array
    {
        $existingMap = DB::table('master_package_entries')
            ->where('package_key', $package['package_key'])
            ->pluck('local_id', 'entry_key')
            ->all();

        $orderedEntries = collect($package['entries'])
            ->sortBy(fn (array $entry): int => array_search($entry['entity_type'], self::ENTITY_ORDER, true))
            ->values()
            ->all();

        $statuses = [];
        $summary = [
            self::STATUS_NEW => 0,
            self::STATUS_LINKED => 0,
            self::STATUS_CONFLICT => 0,
            self::STATUS_SKIPPED => 0,
        ];

        $resolvedKeys = array_fill_keys(array_keys($existingMap), true);

        foreach ($orderedEntries as $entry) {
            $key = $entry['entry_key'];
            $type = $entry['entity_type'];
            $data = $entry['data'];
            $approved = (bool) ($entry['approved'] ?? false);

            if (isset($existingMap[$key])) {
                $status = self::STATUS_LINKED;
                $reason = 'Sudah terhubung ke data lokal organisasi.';
            } elseif ($this->localRowExists($type, $data)) {
                $status = self::STATUS_CONFLICT;
                $reason = 'Kode/nama sudah ada pada data lokal yang belum terhubung.';
            } elseif (! $approved) {
                $status = self::STATUS_SKIPPED;
                $reason = 'Belum disetujui pemilik proses.';
            } elseif ($type === 'waste_type') {
                $categoryKey = $entry['parent_category_key'];
                $characteristicKey = $entry['parent_characteristic_key'] ?? null;

                if (! isset($resolvedKeys[$categoryKey])) {
                    $status = self::STATUS_SKIPPED;
                    $reason = 'Induk kategori belum tersedia atau berkonflik.';
                } elseif ($characteristicKey !== null && ! isset($resolvedKeys[$characteristicKey])) {
                    $status = self::STATUS_SKIPPED;
                    $reason = 'Induk karakteristik belum tersedia atau berkonflik.';
                } else {
                    $status = self::STATUS_NEW;
                    $reason = 'Akan ditambahkan.';
                    $resolvedKeys[$key] = true;
                }
            } else {
                $status = self::STATUS_NEW;
                $reason = 'Akan ditambahkan.';
                $resolvedKeys[$key] = true;
            }

            $summary[$status]++;
            $statuses[$key] = [
                'entry_key' => $key,
                'entity_type' => $type,
                'name' => $data['name'] ?? $key,
                'identifier' => $this->naturalKeyValue($type, $data),
                'status' => $status,
                'reason' => $reason,
            ];
        }

        return [
            'ordered_entries' => $orderedEntries,
            'existing_map' => $existingMap,
            'statuses' => $statuses,
            'preview' => [
                'package_key' => (string) $package['package_key'],
                'version' => (string) $package['version'],
                'summary' => $summary,
                'items' => array_values($statuses),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function naturalKeyValue(string $entityType, array $data): ?string
    {
        return match ($entityType) {
            'waste_category', 'waste_characteristic', 'waste_type' => isset($data['code']) ? (string) $data['code'] : null,
            'waste_source' => isset($data['name']) ? (string) $data['name'] : null,
            'faba_internal_destination', 'faba_purpose' => isset($data['slug']) ? (string) $data['slug'] : null,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function localRowExists(string $entityType, array $data): bool
    {
        return match ($entityType) {
            'waste_category' => WasteCategory::withTrashed()->where('code', $data['code'])->exists(),
            'waste_characteristic' => WasteCharacteristic::withTrashed()->where('code', $data['code'])->exists(),
            'waste_type' => WasteType::withTrashed()->where('code', $data['code'])->exists(),
            'waste_source' => WasteSource::withTrashed()->where('name', $data['name'])->exists(),
            'faba_internal_destination' => FabaInternalDestination::query()->where('slug', $data['slug'])->exists(),
            'faba_purpose' => FabaPurpose::query()->where('slug', $data['slug'])->exists(),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, string>  $resolvedIds
     */
    protected function insertEntry(array $entry, array $resolvedIds, ?string $actorId): string
    {
        $data = $entry['data'];

        return match ($entry['entity_type']) {
            'waste_category' => (string) WasteCategory::query()->create([
                ...$data,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ])->id,
            'waste_characteristic' => (string) WasteCharacteristic::query()->create([
                ...$data,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ])->id,
            'waste_source' => (string) WasteSource::query()->create([
                'name' => $data['name'],
                'is_active' => $data['is_active'] ?? true,
            ])->id,
            'waste_type' => (string) WasteType::query()->create([
                ...$data,
                'category_id' => $resolvedIds[$entry['parent_category_key']],
                'characteristic_id' => isset($entry['parent_characteristic_key'])
                    ? $resolvedIds[$entry['parent_characteristic_key']]
                    : null,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ])->id,
            'faba_internal_destination' => (string) FabaInternalDestination::query()->create([
                'slug' => $data['slug'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ])->id,
            'faba_purpose' => (string) FabaPurpose::query()->create([
                'slug' => $data['slug'],
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_active' => $data['is_active'] ?? true,
            ])->id,
            default => throw new InvalidArgumentException('Tipe entitas tidak didukung: '.$entry['entity_type']),
        };
    }
}
