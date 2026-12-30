<?php

use App\Models\Organization;
use App\Models\Permission;
use App\Models\WasteCategory;
use App\Models\WasteCharacteristic;
use App\Models\WasteRecord;
use App\Models\WasteSource;
use App\Models\WasteType;
use App\Services\MasterStarterPackageInstaller;
use App\Services\TenantReadinessService;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SyntheticOrganizations;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    bootstrapFeatureTestCase();
    $this->fixture = SyntheticOrganizations::build();
});

test('starter package requires a super admin and exact organization confirmation', function () {
    $unit = $this->fixture->unitA;
    $preview = route('admin.organizations.starter-package.preview', $unit);
    $install = route('admin.organizations.starter-package.install', $unit);
    $this->actingAs($this->fixture->supervisorA)->getJson($preview)->assertForbidden();
    $this->postJson($install, ['confirm_code' => $unit->code])->assertForbidden();
    $before = $this->actingAs($this->fixture->superAdmin)->getJson($preview)->assertOk()->json('preview.summary.baru');
    expect($before)->toBeGreaterThan(0);
    $this->postJson($install, ['confirm_code' => 'UNITB'])->assertUnprocessable();
    $this->getJson($preview)->assertJsonPath('preview.summary.baru', $before);
    $this->post($install, ['confirm_code' => $unit->code])->assertRedirect(route('admin.organizations.index'));
    $this->getJson($preview)->assertJsonPath('preview.summary.baru', 0);
});

test('MD-01: readiness check distinguishes empty, incomplete, ready and missing schema', function () {
    $readiness = app(TenantReadinessService::class);
    $tenantService = app(TenantService::class);

    $emptyOrg = $tenantService->provisionOrganization([
        'name' => 'Unit Kosong',
        'code' => 'EMPTY1',
        'is_active' => true,
    ]);

    $emptyStatus = $readiness->check($emptyOrg);
    expect($emptyStatus['status'])->toBe(TenantReadinessService::STATUS_EMPTY);
    expect($emptyStatus['schema_exists'])->toBeTrue();
    expect($emptyStatus['missing_tables'])->toBe([]);

    $tenantService->withRestoredSchema(function () use ($tenantService, $emptyOrg): void {
        $tenantService->switchToSchema($emptyOrg->schema_name);
        WasteCategory::create(['name' => 'Kategori Awal', 'code' => 'CAT-1', 'is_active' => true]);
    });

    $incompleteStatus = $readiness->check($emptyOrg);
    expect($incompleteStatus['status'])->toBe(TenantReadinessService::STATUS_INCOMPLETE_REFERENCES);
    expect($incompleteStatus['issues'])->not->toBeEmpty();

    app(MasterStarterPackageInstaller::class)->install($emptyOrg, $this->fixture->adminA->id);

    $readyStatus = $readiness->check($emptyOrg);
    expect($readyStatus['status'])->toBe(TenantReadinessService::STATUS_READY);

    $fakeOrg = new Organization([
        'name' => 'Missing Schema Org',
        'code' => 'MISS',
        'schema_name' => 'org_nonexistent_'.Str::lower(Str::random(8)),
        'is_active' => true,
    ]);
    $missingStatus = $readiness->check($fakeOrg);
    expect($missingStatus['status'])->toBe(TenantReadinessService::STATUS_SCHEMA_NOT_READY);
    expect($missingStatus['schema_exists'])->toBeFalse();
});

test('MD-01: verified context restores previous schema even after exception', function () {
    $readiness = app(TenantReadinessService::class);
    $tenantService = app(TenantService::class);

    $tenantService->switchToSchema($this->fixture->unitA->schema_name);

    try {
        $readiness->runInVerifiedContext($this->fixture->unitB, function () use (&$seenSchema): void {
            $seenSchema = DB::connection()->selectOne('SELECT current_schema() AS schema', [], false)->schema;
            throw new RuntimeException('boom');
        });
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('boom');
    }

    expect($seenSchema)->toBe($this->fixture->unitB->schema_name);
    expect($tenantService->getCurrentSchema())->toBe($this->fixture->unitA->schema_name);
});

test('MD-02: starter package installs independently per org, is idempotent, and preserves local renames and deactivations', function () {
    $installer = app(MasterStarterPackageInstaller::class);
    $tenantService = app(TenantService::class);

    $resultA = $installer->install($this->fixture->unitA, $this->fixture->adminA->id);
    $resultB = $installer->install($this->fixture->unitB, $this->fixture->adminB->id);

    expect($resultA['installed'])->toBeGreaterThan(0);
    expect($resultB['installed'])->toBe($resultA['installed']);

    $typeA = null;
    $typeB = null;

    $tenantService->withRestoredSchema(function () use ($tenantService, &$typeA, &$typeB): void {
        $tenantService->switchToSchema($this->fixture->unitA->schema_name);
        $sourceA = WasteSource::where('name', 'Bengkel')->firstOrFail();
        $sourceA->update(['name' => 'Bengkel Turbin']);

        $categoryA = WasteCategory::where('code', 'B3-UMUM')->firstOrFail();
        $categoryA->update(['is_active' => false]);

        $typeA = WasteType::where('code', 'B105d')->firstOrFail();

        $tenantService->switchToSchema($this->fixture->unitB->schema_name);
        $typeB = WasteType::where('code', 'B105d')->firstOrFail();
    });

    expect($typeA->id)->not->toBe($typeB->id);

    $reinstallA = $installer->install($this->fixture->unitA, $this->fixture->adminA->id);
    expect($reinstallA['installed'])->toBe(0);
    expect($reinstallA['summary'][MasterStarterPackageInstaller::STATUS_LINKED])->toBe($resultA['installed']);

    $tenantService->withRestoredSchema(function () use ($tenantService): void {
        $tenantService->switchToSchema($this->fixture->unitA->schema_name);
        expect(WasteSource::where('name', 'Bengkel Turbin')->count())->toBe(1);
        expect(WasteSource::where('name', 'Bengkel')->count())->toBe(0);
        expect(WasteCategory::where('code', 'B3-UMUM')->firstOrFail()->is_active)->toBeFalse();

        $tenantService->switchToSchema($this->fixture->unitB->schema_name);
        expect(WasteSource::where('name', 'Bengkel')->count())->toBe(1);
        expect(WasteSource::where('name', 'Bengkel Turbin')->count())->toBe(0);
    });
});

test('MD-02: preview flags code conflicts and skips dependent children and unapproved entries', function () {
    $installer = app(MasterStarterPackageInstaller::class);
    $tenantService = app(TenantService::class);

    $tenantService->withRestoredSchema(function () use ($tenantService): void {
        $tenantService->switchToSchema($this->fixture->unitA->schema_name);
        WasteCategory::create(['name' => 'Kategori Lokal Beda', 'code' => 'B3-OLI', 'is_active' => true]);
    });

    $package = $installer->defaultPackage();
    $package['entries'][] = [
        'entry_key' => 'source.belum_disetujui',
        'entity_type' => 'waste_source',
        'approved' => false,
        'data' => ['name' => 'Kandidat Belum Disahkan', 'is_active' => true],
    ];

    $preview = $installer->preview($this->fixture->unitA, $package);
    $items = collect($preview['items'])->keyBy('entry_key');

    expect($items['category.b3_oli_pelumas']['status'])->toBe(MasterStarterPackageInstaller::STATUS_CONFLICT);
    expect($items['type.oli_bekas']['status'])->toBe(MasterStarterPackageInstaller::STATUS_SKIPPED);
    expect($items['source.belum_disetujui']['status'])->toBe(MasterStarterPackageInstaller::STATUS_SKIPPED);

    $installer->install($this->fixture->unitA, $this->fixture->adminA->id, $package);

    $tenantService->withRestoredSchema(function () use ($tenantService): void {
        $tenantService->switchToSchema($this->fixture->unitA->schema_name);
        expect(WasteCategory::where('code', 'B3-OLI')->firstOrFail()->name)->toBe('Kategori Lokal Beda');
        expect(WasteType::where('code', 'B105d')->exists())->toBeFalse();
        expect(WasteSource::where('name', 'Kandidat Belum Disahkan')->exists())->toBeFalse();
        expect(DB::table('master_package_entries')->where('entry_key', 'category.b3_oli_pelumas')->exists())->toBeFalse();
    });
});

test('MD-03: waste_sources permissions are separated from waste_categories and lookups expose active sources only', function () {
    Permission::firstOrCreate(
        ['slug' => 'waste_sources.view'],
        ['name' => 'View Waste Sources', 'module' => 'waste_sources', 'description' => 'View waste sources']
    );
    Permission::firstOrCreate(
        ['slug' => 'waste_sources.create'],
        ['name' => 'Create Waste Sources', 'module' => 'waste_sources', 'description' => 'Create waste sources']
    );
    Permission::firstOrCreate(
        ['slug' => 'waste_sources.edit'],
        ['name' => 'Edit Waste Sources', 'module' => 'waste_sources', 'description' => 'Edit waste sources']
    );

    $this->fixture->supervisorA->role->permissions()->syncWithoutDetaching(
        Permission::whereIn('slug', ['waste_sources.view', 'waste_sources.create', 'waste_sources.edit'])->pluck('id')
    );

    app(MasterStarterPackageInstaller::class)->install($this->fixture->unitA, $this->fixture->adminA->id);

    $this->actingAs($this->fixture->operatorA1)
        ->get(route('waste-management.master-data.sources.index'))
        ->assertForbidden();

    $this->actingAs($this->fixture->supervisorA)
        ->get(route('waste-management.master-data.sources.index'))
        ->assertOk();

    $this->actingAs($this->fixture->supervisorA)
        ->post(route('waste-management.master-data.sources.store'), [
            'name' => 'Area Boiler',
            'is_active' => true,
        ])
        ->assertRedirect();

    $token = $this->fixture->apiTokenFor($this->fixture->operatorA1);
    $response = $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/lookups')
        ->assertOk();

    $sourceNames = collect($response->json('data.waste_sources'))->pluck('name');
    expect($sourceNames)->toContain('Area Boiler');
});

test('MD-03: cannot deactivate parent category or characteristic while active waste type exists, and locks used waste type history', function () {
    $tenantService = app(TenantService::class);
    app(MasterStarterPackageInstaller::class)->install($this->fixture->unitA, $this->fixture->adminA->id);

    $category = null;
    $characteristic = null;
    $wasteType = null;

    $tenantService->withRestoredSchema(function () use ($tenantService, &$category, &$characteristic, &$wasteType): void {
        $tenantService->switchToSchema($this->fixture->unitA->schema_name);
        $category = WasteCategory::where('code', 'B3-OLI')->firstOrFail();
        $characteristic = WasteCharacteristic::where('code', 'FLAM')->firstOrFail();
        $wasteType = WasteType::where('code', 'B105d')->firstOrFail();
    });

    $this->actingAs($this->fixture->supervisorA)
        ->put(route('waste-management.master-data.categories.update', $category->id), [
            'name' => $category->name,
            'code' => $category->code,
            'description' => $category->description,
            'is_active' => false,
        ])
        ->assertSessionHasErrors('is_active');

    $this->actingAs($this->fixture->supervisorA)
        ->put(route('waste-management.master-data.characteristics.update', $characteristic->id), [
            'name' => $characteristic->name,
            'code' => $characteristic->code,
            'description' => $characteristic->description,
            'is_hazardous' => $characteristic->is_hazardous,
            'is_active' => false,
        ])
        ->assertSessionHasErrors('is_active');

    $tenantService->withRestoredSchema(function () use ($tenantService, $wasteType): void {
        $tenantService->switchToSchema($this->fixture->unitA->schema_name);
        WasteRecord::factory()->create([
            'waste_type_id' => $wasteType->id,
            'created_by' => $this->fixture->operatorA1->id,
            'updated_by' => $this->fixture->operatorA1->id,
        ]);
    });

    $this->actingAs($this->fixture->supervisorA)
        ->put(route('waste-management.master-data.types.update', $wasteType->id), [
            'name' => 'Minyak Pelumas Bekas Revisi',
            'code' => 'B999x',
            'category_id' => $category->id,
            'characteristic_id' => $characteristic->id,
            'storage_period_days' => 90,
            'transport_cost' => 0,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('code');

    $this->actingAs($this->fixture->supervisorA)
        ->put(route('waste-management.master-data.types.update', $wasteType->id), [
            'name' => 'Minyak Pelumas Bekas Revisi',
            'code' => 'B105d',
            'category_id' => $category->id,
            'characteristic_id' => $characteristic->id,
            'storage_period_days' => 180,
            'transport_cost' => 0,
            'is_active' => true,
        ])
        ->assertSessionHasErrors('storage_period_days');

    $token = $this->fixture->apiTokenFor($this->fixture->coordinatorA);
    $this->withToken($token)->putJson('/api/v1/master-data/types/'.$wasteType->id, [
        'name' => $wasteType->name, 'code' => 'B999x', 'category_id' => $category->id,
        'characteristic_id' => $characteristic->id, 'storage_period_days' => 180,
        'transport_cost' => 0, 'is_active' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors(['code', 'storage_period_days']);
    $this->withToken($token)->putJson('/api/v1/master-data/categories/'.$category->id, [
        'name' => $category->name, 'code' => $category->code, 'is_active' => false,
    ])->assertUnprocessable()->assertJsonValidationErrors('is_active');
});

test('active references change B3 readiness locally without blocking FABA', function () {
    $unit = $this->fixture->unitA;
    $service = app(TenantReadinessService::class);
    app(MasterStarterPackageInstaller::class)->install($unit, $this->fixture->adminA->id);
    $before = $service->check($this->fixture->unitB);
    $service->runInVerifiedContext($unit, fn () => \App\Models\WasteSource::query()->update(['is_active' => false]));
    expect($service->check($unit)['status'])->toBe(TenantReadinessService::STATUS_INCOMPLETE_REFERENCES)
        ->and($service->check($unit)['processes']['FABA · Produksi'])->toBeNull()
        ->and($service->check($this->fixture->unitB))->toBe($before);
    $url = route('waste-management.readiness');
    $this->actingAs($this->fixture->operatorA1)->get($url)->assertForbidden();
    $this->actingAs($this->fixture->coordinatorA)->get($url)->assertOk();
    $service->runInVerifiedContext($unit, fn () => \App\Models\WasteSource::firstOrFail()->update(['is_active' => true]));
    expect($service->check($unit)['status'])->toBe(TenantReadinessService::STATUS_READY);
});
