<?php

use App\Models\User;
use App\Services\TenantService;
use App\Services\UnifiedDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SyntheticOrganizations;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    bootstrapFeatureTestCase();
    $this->fixture = SyntheticOrganizations::build();
});

test('standard roles stay scoped to their own organization', function () {
    foreach (['coordinator' => 2, 'supervisor' => 3, 'admin' => 4] as $role => $count) {
        foreach ([1, 2] as $unit) {
            $user = User::query()->where('organization_id', $this->fixture->{'unit'.($unit === 1 ? 'A' : 'B')}->id)
                ->whereHas('role', fn ($q) => $q->where('slug', $role))->firstOrFail();

            $this->actingAs($user)->get(route('waste-management.records.index'))->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('organizationContext.organization.id', $this->fixture->{'unit'.($unit === 1 ? 'A' : 'B')}->id)
                    ->has('wasteRecords', 1)
                    ->where('wasteRecords.0.id', $this->fixture->wasteRecords[$unit === 1 ? 'A' : 'B']->id));

            $foreign = $this->fixture->wasteRecords[$unit === 1 ? 'B' : 'A'];
            $this->get(route('waste-management.records.show', $foreign->id))->assertNotFound();
        }
    }
});

test('operators see only their own organization and never another one', function () {
    $this->actingAs($this->fixture->operatorA1)->get(route('waste-management.records.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organizationContext.organization.id', $this->fixture->unitA->id)
            ->has('wasteRecords', 1)
            ->where('wasteRecords.0.id', $this->fixture->wasteRecords['A']->id));

    $this->actingAs($this->fixture->operatorA2)->get(route('waste-management.records.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organizationContext.organization.id', $this->fixture->unitA->id)
            ->has('wasteRecords', 0));

    $this->actingAs($this->fixture->operatorB1)->get(route('waste-management.records.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organizationContext.organization.id', $this->fixture->unitB->id)
            ->has('wasteRecords', 1)
            ->where('wasteRecords.0.id', $this->fixture->wasteRecords['B']->id));

    $this->get(route('waste-management.records.show', $this->fixture->wasteRecords['A']->id))->assertNotFound();
});

test('A to B to A requests stay separated on the same process even after an exception', function () {
    $assertUnitA = function (): void {
        $this->get(route('waste-management.records.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('organizationContext.organization.id', $this->fixture->unitA->id)
                ->where('wasteRecords.0.id', $this->fixture->wasteRecords['A']->id));
    };
    $assertUnitB = function (): void {
        $this->get(route('waste-management.records.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('organizationContext.organization.id', $this->fixture->unitB->id)
                ->where('wasteRecords.0.id', $this->fixture->wasteRecords['B']->id));
    };

    $this->actingAs($this->fixture->operatorA1);
    $assertUnitA();

    $this->mock(UnifiedDashboardService::class)
        ->shouldReceive('getUnifiedData')
        ->andThrow(new RuntimeException('Synthetic mid-request failure'));
    $this->get(route('dashboard'))->assertStatus(500);

    $this->actingAs($this->fixture->coordinatorB);
    $assertUnitB();

    $this->actingAs($this->fixture->operatorA1);
    $assertUnitA();
});

test('inactive organization keeps ordinary users out of tenant data', function () {
    $this->actingAs($this->fixture->inactiveUnitUser)->get(route('dashboard'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('OrganizationRequired')->where('organizationContext.organization', null));
    $this->get(route('waste-management.records.index'))->assertForbidden();
    $this->post(route('waste-management.records.store'), [])->assertStatus(409);

    $token = $this->fixture->apiTokenFor($this->fixture->inactiveUnitUser);
    $this->withToken($token)->getJson('/api/v1/waste-records')
        ->assertStatus(503)
        ->assertJsonPath('error_code', 'TENANT_NOT_READY');

    $this->actingAs($this->fixture->operatorA1)->get(route('waste-management.records.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('wasteRecords.0.id', $this->fixture->wasteRecords['A']->id));
});

test('account with a deactivated role has no effective permissions', function () {
    $user = $this->fixture->inactiveRoleUser;

    expect($user->fresh()->hasPermission('waste_records.view_own'))->toBeFalse()
        ->and($user->fresh()->hasRole('inactive_probe'))->toBeFalse();

    $this->actingAs($user)->get(route('waste-management.records.index'))->assertForbidden();
    $this->get(route('dashboard'))->assertOk();
});

test('missing tenant schema keeps 503 on web and api', function () {
    $tenants = app(TenantService::class);
    $organization = $tenants->provisionOrganization(['name' => 'Unit Tanpa Skema', 'code' => 'UNITZ', 'is_active' => true]);
    $user = User::factory()->create([
        'organization_id' => $organization->id,
        'role_id' => $this->fixture->operatorA1->role_id,
        'is_super_admin' => false,
    ]);

    $tenants->dropSchema($organization->schema_name);

    $this->actingAs($user)->get(route('dashboard'))->assertStatus(503);
    $this->get(route('waste-management.records.index'))->assertStatus(503);

    $token = $this->fixture->apiTokenFor($user);
    $this->withToken($token)->getJson('/api/v1/waste-records')
        ->assertStatus(503)
        ->assertJsonPath('error_code', 'TENANT_NOT_READY');
});

test('account without organization has an explicit safe state', function () {
    $this->actingAs($this->fixture->unassignedUser)->get(route('dashboard'))->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('OrganizationRequired'));
    $this->get(route('waste-management.records.index'))->assertForbidden();
    $this->post(route('waste-management.records.store'), [])->assertStatus(409);

    $token = $this->fixture->apiTokenFor($this->fixture->unassignedUser);
    $this->withToken($token)->getJson('/api/v1/waste-records')
        ->assertStatus(503)
        ->assertJsonPath('error_code', 'TENANT_NOT_READY');
});
