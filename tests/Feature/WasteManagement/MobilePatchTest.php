<?php

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use App\Services\TenantService;

beforeEach(function () {
    $this->withoutVite();
    config(['hauling-plans.enabled' => true]);
    $this->organization = Organization::factory()->create();
    $this->tenants = app(TenantService::class);
    $this->tenants->createSchema($this->organization->schema_name);
    $this->tenants->runMigrationsForTenant($this->organization->schema_name, 'database/migrations/tenant');
    $this->tenants->switchToPublic();
    $role = Role::query()->where('slug', 'super_admin')->value('id');
    $this->creator = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role, 'is_super_admin' => true, 'email_verified_at' => now()]);
    $this->supervisor = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role, 'is_super_admin' => true, 'email_verified_at' => now()]);
    $this->actingAs($this->creator);
    $this->tenants->switchToSchema($this->organization->schema_name);
    $this->record = WasteRecord::factory()->approved()->create(['quantity' => 100, 'unit' => 'kg', 'created_by' => $this->creator->id]);
});

afterEach(function () {
    $this->tenants->switchToPublic();
});

function mobilePatchToken($user): string
{
    $token = \Illuminate\Support\Str::random(40);
    \App\Models\ApiToken::create(['user_id' => $user->id, 'name' => 'patch-test',
        'token' => hash('sha256', $token), 'expires_at' => now()->addHour()]);

    return $token;
}

test('mobile summary requires authentication and reports the active organization', function () {
    $this->getJson('/api/v1/mobile/operations')->assertUnauthorized();
    $this->withToken(mobilePatchToken($this->creator))->getJson('/api/v1/mobile/operations')
        ->assertOk()->assertJsonPath('data.organization_id', $this->organization->id)
        ->assertJsonPath('data.contract_version', 1)
        ->assertJsonPath('data.minimum_transaction_days', 7);
});

test('mobile candidates and date filters are scoped and validated', function () {
    $this->withToken(mobilePatchToken($this->creator))->getJson('/api/v1/mobile/plan-candidates')
        ->assertOk()->assertJsonPath('data.0.id', $this->record->id)
        ->assertJsonPath('data.0.available_quantity', 100);
    $this->getJson('/api/v1/hauling-plans?from=invalid')->assertUnprocessable();
    $this->getJson('/api/v1/hauling-plans?from=2026-12-22&to=2026-12-20')->assertUnprocessable();
});

test('mobile multi batch rollback and idempotency use one atomic API request', function () {
    $second = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id,
        'quantity' => 25, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    $this->withToken(mobilePatchToken($this->creator));
    $payload = ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '20.00'],
        ['waste_record_id' => $second->id, 'quantity' => '25.01'],
    ]];
    $this->postJson('/api/v1/hauling-plans', $payload, ['Idempotency-Key' => 'api-batch-retry'])->assertUnprocessable();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0);
    $payload['items'][1]['quantity'] = '25.00';
    $this->postJson('/api/v1/hauling-plans', $payload, ['Idempotency-Key' => 'api-batch-retry'])->assertCreated();
    $this->postJson('/api/v1/hauling-plans', $payload, ['Idempotency-Key' => 'api-batch-retry'])
        ->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(2);
});

test('mobile candidates isolate organizations and reject accounts without permissions', function () {
    $other = Organization::factory()->create(['code' => 'PATCH'.strtoupper(\Illuminate\Support\Str::random(12)), 'schema_name' => 'tenant_patch_'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8))]);
    $this->tenants->createSchema($other->schema_name);
    $this->tenants->runMigrationsForTenant($other->schema_name, 'database/migrations/tenant');
    $this->tenants->switchToSchema($other->schema_name);
    $foreign = WasteRecord::factory()->approved()->create(['created_by' => $this->creator->id]);
    $this->tenants->switchToPublic();
    $this->withToken(mobilePatchToken($this->creator))->getJson('/api/v1/mobile/plan-candidates')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->record->id);
    $this->getJson('/api/v1/waste-records/'.$foreign->id)->assertNotFound();
    $role = Role::create(['name' => 'Patch without rights', 'slug' => 'patch-without-rights', 'is_active' => true]);
    $limited = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role->id, 'is_super_admin' => false]);
    $this->withToken(mobilePatchToken($limited))->getJson('/api/v1/mobile/plan-candidates')->assertForbidden();
    $this->getJson('/api/v1/mobile/operations')->assertOk()
        ->assertJsonPath('data.features.multi_batch', false)->assertJsonCount(0, 'data.projections');
});

test('mobile151 candidates paginate only unallocated stock and include recording date', function () {
    foreach (range(1, 51) as $i) {
        $record = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id, 'created_by' => $this->creator->id, 'quantity' => 10, 'unit' => 'kg', 'date' => today()->subDays(20)]);
        WasteHaulingPlan::create(['waste_record_id' => $record->id, 'planned_date' => today()->toDateString(), 'quantity' => 10, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $this->creator->id, 'submitted_by' => $this->creator->id, 'submitted_at' => now()]);
    }
    $this->withToken(mobilePatchToken($this->creator))->getJson('/api/v1/mobile/plan-candidates')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.pagination.total', 1)->assertJsonPath('data.0.id', $this->record->id)->assertJsonPath('data.0.date', $this->record->date->toDateString());
});

test('mobile151 as of and timezone agree across midnight', function () {
    config(['app.timezone' => 'UTC', 'hauling-plans.timezone' => 'Asia/Jakarta']);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-20 18:30:00', 'UTC'));
    $this->withToken(mobilePatchToken($this->creator))->getJson('/api/v1/mobile/operations')->assertOk()->assertJsonPath('data.as_of', '2026-12-21')->assertJsonPath('data.timezone', 'Asia/Jakarta');
});

test('mobile151 plan responses retain the shared success envelope', function () {
    $this->withToken(mobilePatchToken($this->creator));
    $id = $this->postJson('/api/v1/hauling-plans', ['waste_record_id' => $this->record->id, 'quantity' => 15, 'planned_date' => today()->toDateString()])->assertCreated()->assertJsonStructure(['success', 'message', 'data', 'meta'])->json('data.0.id');
    $this->getJson('/api/v1/hauling-plans/'.$id)->assertOk()->assertJsonStructure(['success', 'message', 'data', 'meta']);
    $this->getJson('/api/v1/hauling-plans')->assertOk()->assertJsonStructure(['success', 'message', 'data', 'meta' => ['pagination']]);
    $this->withToken(mobilePatchToken($this->supervisor))->postJson('/api/v1/hauling-plans/'.$id.'/approve')->assertOk()->assertJsonStructure(['success', 'message', 'data', 'meta']);
});
