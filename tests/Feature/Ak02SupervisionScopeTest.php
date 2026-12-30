<?php

use App\Models\Permission;
use App\Models\Role;
use App\Models\WasteRecord;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SyntheticOrganizations;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    bootstrapFeatureTestCase();
    $this->fixture = SyntheticOrganizations::build();
});

test('operator sees only own records in lists, details and counts', function () {
    $tenants = app(TenantService::class);
    $tenants->switchToSchema($this->fixture->unitA->schema_name);
    WasteRecord::factory()->draft()->create([
        'waste_type_id' => $this->fixture->wasteTypes['A']->id,
        'record_number' => 'WR-SYN-A2',
        'created_by' => $this->fixture->operatorA2->id,
    ]);
    $tenants->switchToPublic();

    $this->actingAs($this->fixture->operatorA1)->get(route('waste-management.records.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('wasteRecords', 1)
            ->where('wasteRecords.0.id', $this->fixture->wasteRecords['A']->id)
            ->where('recordSummary.total', 1));

    $a2Record = WasteRecord::query()->where('record_number', 'WR-SYN-A2')->firstOrFail();
    $this->get(route('waste-management.records.show', $a2Record->id))->assertForbidden();
    $this->get(route('waste-management.records.show', $this->fixture->wasteRecords['B']->id))->assertNotFound();
    $this->get(route('waste-management.records.edit', $a2Record->id))->assertForbidden();

    $this->actingAs($this->fixture->operatorA2)->get(route('waste-management.records.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('wasteRecords', 1)->where('recordSummary.total', 1));
});

test('operator is blocked from supervisor pages while supervisors keep working', function () {
    $operatorBlocked = [
        'waste-management.b3.dashboard' => [],
        'waste-management.reports.index' => [],
        'waste-management.reports.storage.xlsx' => ['end_date' => '2026-12-31', 'year' => 2026],
        'waste-management.balance.index' => [],
        'waste-management.balance.export.csv' => [],
        'waste-management.records.export.csv' => [],
        'waste-management.faba.dashboard' => [],
        'waste-management.faba.recaps.monthly' => [],
        'waste-management.faba.adjustments.index' => [],
        'waste-management.faba.approvals.index' => [],
        'waste-management.faba.reports.index' => [],
        'waste-management.audit.index' => [],
        'waste-management.master-data.types.index' => [],
        'waste-management.master-data.categories.index' => [],
        'waste-management.master-data.characteristics.index' => [],
        'waste-management.master-data.vendors.index' => [],
        'waste-management.records.pending-approval' => [],
        'waste-management.haulings.pending-approval' => [],
        'admin.users.index' => [],
    ];

    $this->actingAs($this->fixture->operatorA1);
    foreach ($operatorBlocked as $routeName => $params) {
        $this->get(route($routeName, $params))->assertForbidden($routeName);
    }

    $this->actingAs($this->fixture->supervisorA);
    foreach (['waste-management.b3.dashboard', 'waste-management.reports.index', 'waste-management.balance.index', 'waste-management.faba.recaps.monthly', 'waste-management.master-data.types.index'] as $routeName) {
        $this->get(route($routeName))->assertOk($routeName);
    }
});

test('mobile daily work hides other operators FABA and denies every direct CSV export', function () {
    $id = $this->fixture->fabaMovements['A']->id;
    $this->withToken($this->fixture->apiTokenFor($this->fixture->operatorA1))
        ->getJson('/api/v1/faba/production/'.$id)->assertOk();
    $this->withToken($this->fixture->apiTokenFor($this->fixture->operatorA2))
        ->getJson('/api/v1/faba/production/'.$id)->assertNotFound();
    $this->getJson('/api/v1/faba/production')->assertOk()->assertDontSee($id);
    foreach (['categories', 'characteristics', 'types', 'vendors'] as $entity) {
        $this->getJson('/api/v1/master-data/'.$entity)->assertForbidden();
        $this->postJson('/api/v1/master-data/'.$entity, [])->assertForbidden();
    }
    foreach (['waste-records', 'faba/production', 'faba/utilization'] as $path) {
        $this->getJson('/api/v1/'.$path.'/export/csv')->assertForbidden();
    }
});

test('mobile api gives operators only their own working scope', function () {
    config(['hauling-plans.enabled' => true]);

    $operatorToken = $this->fixture->apiTokenFor($this->fixture->operatorA1);
    $this->withToken($operatorToken)->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.waste.total_records', 1)
        ->assertJsonMissingPath('data.faba');
    $this->withToken($operatorToken)->getJson('/api/v1/mobile/operations')->assertOk()
        ->assertJsonPath('data.features.multi_batch', false)
        ->assertJsonCount(0, 'data.projections');
    $this->withToken($operatorToken)->getJson('/api/v1/mobile/plan-candidates')->assertForbidden();

    $supervisorToken = $this->fixture->apiTokenFor($this->fixture->supervisorA);
    $this->withToken($supervisorToken)->getJson('/api/v1/dashboard')->assertOk()
        ->assertJsonPath('data.waste.total_records', 1)
        ->assertJsonStructure(['data' => ['faba']]);
    $this->withToken($supervisorToken)->getJson('/api/v1/mobile/operations')->assertOk()
        ->assertJsonPath('data.features.multi_batch', true);

    $coordinatorToken = $this->fixture->apiTokenFor($this->fixture->coordinatorA);
    $this->withToken($coordinatorToken)->getJson('/api/v1/mobile/plan-candidates')->assertOk();

    // Old clients keep logging in and reading their own profile.
    $this->withToken($operatorToken)->getJson('/api/v1/auth/me')->assertOk()
        ->assertJsonPath('data.organization.id', $this->fixture->unitA->id);
});

test('plan creation is separated from realization per role matrix', function () {
    config(['hauling-plans.enabled' => true]);
    $tenants = app(TenantService::class);
    $tenants->switchToSchema($this->fixture->unitA->schema_name);
    $record = WasteRecord::factory()->approved()->create([
        'waste_type_id' => $this->fixture->wasteTypes['A']->id,
        'record_number' => 'WR-SYN-APPROVED-A',
        'quantity' => 100,
        'unit' => 'kg',
        'created_by' => $this->fixture->operatorA1->id,
    ]);
    $tenants->switchToPublic();

    $planPayload = [
        'waste_record_id' => $record->id,
        'quantity' => '40.00',
        'planned_date' => now()->toDateString(),
    ];

    $this->actingAs($this->fixture->operatorA1)
        ->post(route('waste-management.hauling-plans.store'), $planPayload)->assertForbidden();
    $tenants->switchToSchema($this->fixture->unitA->schema_name);
    expect(\App\Models\WasteHaulingPlan::count())->toBe(0);
    $tenants->switchToPublic();

    $this->actingAs($this->fixture->coordinatorA)
        ->post(route('waste-management.hauling-plans.store'), $planPayload)
        ->assertSessionHasNoErrors()->assertRedirect();
    $tenants->switchToSchema($this->fixture->unitA->schema_name);
    $plan = \App\Models\WasteHaulingPlan::query()->firstOrFail();
    expect($plan->created_by)->toBe($this->fixture->coordinatorA->id);
    $tenants->switchToPublic();

    $this->actingAs($this->fixture->supervisorA)
        ->post(route('waste-management.hauling-plans.approve', $plan), ['approval_notes' => 'Sesuai jadwal'])
        ->assertSessionHasNoErrors();

    // The operator can realize the approved coordinator plan but not manage it.
    $this->actingAs($this->fixture->operatorA1)
        ->post(route('waste-management.haulings.store'), [
            'waste_record_id' => $record->id,
            'waste_hauling_plan_id' => $plan->id,
            'hauling_date' => now()->toDateString(),
            'quantity' => '25.00',
        ])->assertSessionHasNoErrors()->assertRedirect();
    $this->post(route('waste-management.hauling-plans.schedule', $plan), [
        'decision' => 'request', 'requested_date' => now()->addDays(3)->toDateString(), 'reason' => 'Perubahan jadwal uji',
    ])->assertForbidden();
});

test('permissions sync standard is surgical idempotent and flags custom roles', function () {
    // Simulate an old installation: operator still holds supervision-era slugs.
    $operator = Role::query()->where('slug', 'operator')->firstOrFail();
    $legacySlugs = [
        'waste_records.view_all', 'faba_dashboard.view', 'faba_recaps.view', 'faba_reports.export',
        'faba_adjustments.view', 'faba_adjustments.create', 'faba_adjustments.edit',
        'faba_approvals.view', 'faba_approvals.submit',
        'waste_categories.view', 'waste_characteristics.view', 'waste_types.view', 'vendors.view',
    ];
    $operator->permissions()->syncWithoutDetaching(Permission::query()->whereIn('slug', $legacySlugs)->pluck('id'));

    $custom = Role::query()->create(['name' => 'Tim Khusus', 'slug' => 'custom_probe', 'description' => 'Peran kustom uji', 'level' => 30, 'is_active' => true]);
    $custom->permissions()->attach(Permission::query()->whereIn('slug', ['waste_records.view_all', 'waste_records.view_own'])->pluck('id'));

    $permissionCount = Permission::query()->count();
    $dryRun = $this->artisan('permissions:sync-standard', ['--dry-run' => true])->run();
    expect($dryRun)->toBe(0)->and(Permission::query()->count())->toBe($permissionCount);
    expect($operator->fresh()->permissions()->whereIn('slug', $legacySlugs)->count())->toBe(count($legacySlugs));

    expect($this->artisan('permissions:sync-standard')->run())->toBe(0);
    $operatorSlugs = $operator->fresh()->permissions()->pluck('slug');
    foreach ($legacySlugs as $slug) {
        expect($operatorSlugs)->not->toContain($slug);
    }
    foreach (['waste_records.view_own', 'waste_records.create', 'waste_records.edit_own', 'waste_records.submit', 'waste_hauling.view_own', 'waste_hauling.create', 'waste_hauling.submit', 'waste_hauling.cancel', 'dashboard.view', 'faba_production.view', 'faba_production.create', 'faba_production.edit', 'faba_utilization.view', 'faba_utilization.create', 'faba_utilization.edit'] as $slug) {
        expect($operatorSlugs)->toContain($slug);
    }

    foreach (['supervisor', 'admin', 'super_admin'] as $slug) {
        $role = Role::query()->where('slug', $slug)->firstOrFail();
        expect($role->permissions()->whereIn('slug', ['b3_dashboard.view', 'b3_reports.view', 'b3_balance.view', 'b3_reports.export', 'hauling_plans.manage'])->count())->toBe(5);
    }
    expect(Role::query()->where('slug', 'coordinator')->firstOrFail()->permissions()->where('slug', 'hauling_plans.manage')->count())->toBe(1);

    // The custom role is untouched and flagged for the reviewer.
    expect($custom->fresh()->permissions()->whereIn('slug', ['waste_records.view_all', 'waste_records.view_own'])->count())->toBe(2);

    // Running twice produces the same state.
    expect($this->artisan('permissions:sync-standard')->run())->toBe(0);
    expect($operator->fresh()->permissions()->pluck('slug')->all())->toEqual($operatorSlugs->all());
});
