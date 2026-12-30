<?php

use App\Models\WasteHauling;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use App\Services\OperationalInsights;
use App\Services\TenantService;
use Tests\Support\SyntheticOrganizations;

test('three of four due batches match the report, export and mobile scope', function () {
    $this->withoutVite();
    config(['hauling-plans.enabled' => true]);
    $set = SyntheticOrganizations::build();
    app(TenantService::class)->switchToSchema($set->unitA->schema_name);
    foreach (range(1, 4) as $n) {
        $this->actingAs($set->coordinatorA);
        $record = WasteRecord::factory()->approved()->create(['quantity' => 100, 'unit' => 'kg', 'date' => today()->subDays(10), 'created_by' => $set->coordinatorA->id]);
        $base = ['quantity' => 80, 'unit' => 'kg', 'waste_record_id' => $record->id, 'created_by' => $set->coordinatorA->id, 'status' => 'pending_approval', 'submitted_by' => $set->coordinatorA->id, 'submitted_at' => now()];
        $plan = WasteHaulingPlan::create($base + ['planned_date' => today()->subDay()]);
        $this->actingAs($set->supervisorA);
        $plan->approve($set->supervisorA->id);
        $this->actingAs($set->coordinatorA);
        $actual = WasteHauling::create(['quantity' => $n === 4 ? 10 : 80, 'hauling_date' => today()->subDay(), 'waste_hauling_plan_id' => $plan->id] + $base);
        $this->actingAs($set->supervisorA);
        if ($n !== 4) {
            $actual->approve($set->supervisorA->id);
        }
    }
    foreach ([4, 10] as $age) {
        WasteRecord::factory()->create(['unit' => 'kg', 'status' => 'pending_review', 'submitted_at' => now()->subHours($age), 'created_by' => $set->operatorA1->id]);
        \App\Models\OperationalAuditLog::create(['actor_id' => $set->supervisorA->id, 'module' => 'waste_records', 'reference_id' => $record->id, 'action' => 'reject', 'details' => ['before' => ['status' => 'pending_review'], 'after' => ['status' => 'rejected', 'record_number' => $record->record_number]]]);
    }
    $url = route('waste-management.insights', ['unit' => 'kg']);
    $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->where('pending.median', 7)->where('pending.oldest', 10)->where('returns.unique', 1)->where('returns.count', 2)->where('percent', 75)->where('due', 4)->where('late', 1)->has('rows', 4));
    $this->get($url.'&late=1')->assertInertia(fn ($p) => $p->has('rows', 1)->where('rows.0.remaining', 70)->where('rows.0.pending', 10));
    $csv = $this->get($url.'&export=1')->assertOk()->streamedContent();
    expect(explode("\n", trim($csv)))->toHaveCount(5);
    $this->actingAs($set->operatorA1)->get($url.'&export=1')->assertForbidden();
    $this->actingAs($set->supervisorB)->get($url)->assertInertia(fn ($p) => $p->where('due', 0)->where('percent', null));
    $this->withToken($set->apiTokenFor($set->supervisorA))->getJson('/api/v1/workday/insights?unit=kg')->assertOk()->assertJsonPath('data.percent', 75);
});

test('capacity forecast explains unavailable data and counts calendar days', function () {
    $service = app(OperationalInsights::class);
    expect($service->forecast(80, 100, 60, 10))->toMatchArray(['days' => 10, 'active_rate' => 6, 'rate' => 2])
        ->and($service->forecast(80, 0, 60, 10)['message'])->toBe('Kapasitas belum diatur')
        ->and($service->forecast(110, 100, 60, 10))->toMatchArray(['excess' => 10.0, 'days' => null])
        ->and($service->forecast(80, 100, 60, 6)['days'])->toBeNull()
        ->and($service->forecast(80, 100, 0, 7)['days'])->toBeNull()
        ->and($service->forecast(80, 100, -60, 7)['days'])->toBeNull()
        ->and($service->forecast(80, 100, 60, 7, false)['days'])->toBeNull();
});
