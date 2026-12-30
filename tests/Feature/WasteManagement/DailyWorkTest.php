<?php

use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use App\Services\TenantService;
use Tests\Support\SyntheticOrganizations;

beforeEach(function () {

    $this->withoutVite();
    $this->set = SyntheticOrganizations::build();
    config(['hauling-plans.enabled' => true]);
    $this->actor = $this->set->operatorA1;
    $this->actingAs($this->actor);
    app(TenantService::class)->switchToSchema($this->set->unitA->schema_name);
});

test('daily revisions show five previews and all owned corrections across web and mobile', function () {
    $record = $this->set->wasteRecords['A'];
    $rows = WasteRecord::factory()->count(8)->create(['status' => 'rejected', 'waste_type_id' => $record->waste_type_id, 'created_by' => $this->actor->id, 'rejection_reason' => 'Periksa berat']);
    WasteRecord::factory()->count(2)->create(['status' => 'rejected', 'created_by' => $this->set->operatorA2->id]);
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p->where('workQueue.counts.revision', 8)->has('workQueue.items', 5));
    $this->get(route('dashboard', ['queue' => 'revision']))->assertOk()->assertInertia(fn ($p) => $p->has('workQueue.items', 8));
    $this->put(route('waste-management.records.update', [$rows->first()->id, 'queue_page' => 1]), [
        'date' => today()->toDateString(), 'waste_type_id' => $record->waste_type_id, 'quantity' => 20, 'unit' => 'kg', 'revision_action' => 'resubmit',
    ])->assertRedirect(route('dashboard', ['queue' => 'revision', 'queue_page' => 1]))->assertSessionHas('focusQueue', true);
    $this->withToken($this->set->apiTokenFor($this->actor))->getJson('/api/v1/mobile/operations?queue=revision')->assertOk()->assertJsonPath('data.work_queue.counts.revision', 7)->assertJsonCount(7, 'data.work_queue.items');
});

test('shift handover rejects stale owners and foreign recipients and keeps the initial schedule', function () {
    $set = $this->set;
    $record = WasteRecord::factory()->approved()->create(['quantity' => 100, 'unit' => 'kg', 'created_by' => $this->actor->id, 'date' => today()->subDays(3)]);
    $plan = WasteHaulingPlan::create(['waste_record_id' => $record->id, 'planned_date' => today()->subDay(), 'quantity' => 80, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $set->coordinatorA->id, 'submitted_by' => $set->coordinatorA->id, 'submitted_at' => now()]);
    $this->actingAs($set->supervisorA);
    $plan->approve($set->supervisorA->id);
    $url = route('waste-management.handover', $plan->id);
    $claim = ['action' => 'claim', 'version' => 0];
    $this->actingAs($this->actor)->postJson($url, $claim)->assertForbidden();
    config(['hauling-plans.handover' => true]);
    $detail = route('waste-management.hauling-plans.show', $plan->id);
    $this->get($detail)->assertInertia(fn ($p) => $p->where('plan.abilities.can_realize', false));
    $this->post($url, $claim)->assertRedirect();
    $this->get($detail)->assertInertia(fn ($p) => $p->where('plan.abilities.can_realize', true));
    $service = app(\App\Services\PlanHandover::class);
    $version = $service->current($plan->id)->id;
    $this->actingAs($set->operatorA2)->postJson($url, $claim)->assertUnprocessable();
    $offer = ['action' => 'offer', 'version' => $version, 'reason' => 'Akhir shift'];
    $this->actingAs($this->actor)->postJson($url, $offer + ['recipient' => $set->operatorB1->id])->assertNotFound();
    $this->post($url, $offer + ['recipient' => $set->operatorA2->id])->assertRedirect();
    $this->actingAs($set->operatorA2)->post($url, ['action' => 'accept', 'version' => $service->current($plan->id)->id])->assertRedirect();
    expect($service->current($plan->id)->owner_id)->toBe($set->operatorA2->id)
        ->and($plan->fresh()->created_by)->toBe($set->coordinatorA->id);
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p->where('dailyPlans.0.claim.mine', true)->where('dailyPlans.0.record_number', $record->record_number));
    $this->actingAs($this->actor);
    $actual = ['waste_record_id' => $record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => today(), 'unit' => 'kg', 'quantity' => 10, 'status' => 'pending_approval', 'created_by' => $this->actor->id, 'submitted_by' => $this->actor->id, 'submitted_at' => now()];
    expect(fn () => \App\Models\WasteHauling::create($actual))->toThrow(\App\Exceptions\OperationalConflict::class);
    $set->coordinatorA->update(['role_id' => $set->operatorA1->role_id]);
    $this->actingAs($set->supervisorA)->post($url, ['action' => 'assign', 'version' => $service->current($plan->id)->id, 'recipient' => $this->actor->id, 'reason' => 'Ganti shift'])->assertRedirect();
    expect($service->current($plan->id)->owner_id)->toBe($this->actor->id);
    $this->actingAs($this->actor);
    \App\Models\WasteHauling::create($actual);
    $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('dailyPlans.0.pending', 10)->where('dailyPlans.0.balance', 70));
    app(TenantService::class)->switchToSchema($set->unitA->schema_name);
    $migration = require database_path('migrations/tenant/2026_12_30_072458_create_hauling_plan_claims_table.php');
    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Riwayat serah terima sudah ada');
    config(['hauling-plans.handover' => false]);
    expect($service->enabled())->toBeFalse()->and($service->current($plan->id)->owner_id)->toBe($this->actor->id);
});

test('locked production requires help while an open utilization and B3 revision link directly to edit', function () {
    $this->set->fabaMovements['A']->update(['approval_status' => 'rejected', 'rejection_note' => 'Cek produksi']);
    \App\Models\FabaMonthlyApproval::create(['year' => 2026, 'month' => 3, 'status' => 'submitted', 'submitted_by' => $this->set->coordinatorA->id, 'submitted_at' => now()]);
    \App\Models\FabaMovement::factory()->create(['created_by' => $this->actor->id, 'transaction_date' => '2026-04-12', 'period_year' => 2026, 'period_month' => 4, 'approval_status' => 'rejected', 'movement_type' => 'utilization_external', 'rejection_note' => 'Cek mitra']);
    WasteRecord::factory()->create(['created_by' => $this->actor->id, 'status' => 'rejected']);
    $this->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p->where('workQueue.counts.revision', 2)->where('workQueue.counts.help', 1));
    $this->get(route('dashboard', ['queue' => 'help']))->assertInertia(fn ($p) => $p->where('workQueue.items.0.reason', 'Cek produksi')->where('workQueue.items.0.kind', 'faba.production'));
});

test('identical allocations stay distinct across local midnight and partial hauling only reserves the selected batch', function () {
    config(['hauling-plans.timezone' => 'Asia/Jakarta']);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-30 23:59:00', 'Asia/Jakarta'));
    $set = $this->set;
    $plans = [];
    foreach (['Bengkel', 'Turbin'] as $source) {
        $this->actingAs($set->coordinatorA);
        $record = WasteRecord::factory()->approved()->create(['quantity' => 100, 'unit' => 'kg', 'created_by' => $this->actor->id, 'source' => $source, 'date' => '2026-12-28']);
        $plan = WasteHaulingPlan::create(['waste_record_id' => $record->id, 'planned_date' => '2026-12-30', 'quantity' => 80, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $set->coordinatorA->id, 'submitted_by' => $set->coordinatorA->id, 'submitted_at' => now()]);
        $this->actingAs($set->supervisorA);
        $plan->approve($set->supervisorA->id);
        $plans[] = $plan;
    }
    $before = $this->actingAs($this->actor)->get(route('dashboard'))->assertOk()->viewData('page')['props']['dailyPlans'];
    expect(collect($before)->pluck('source')->sort()->values()->all())->toBe(['Bengkel', 'Turbin'])
        ->and(collect($before)->pluck('record_number')->unique())->toHaveCount(2)
        ->and(collect($before)->where('late', true))->toBeEmpty();
    $this->travel(2)->minutes();
    app(TenantService::class)->switchToSchema($set->unitA->schema_name);
    \App\Models\WasteHauling::create(['waste_record_id' => $plans[1]->waste_record_id, 'waste_hauling_plan_id' => $plans[1]->id, 'hauling_date' => '2026-12-30', 'unit' => 'kg', 'quantity' => 25, 'status' => 'pending_approval', 'created_by' => $this->actor->id, 'submitted_by' => $this->actor->id, 'submitted_at' => now()]);
    $after = $this->get(route('dashboard'))->assertOk()->viewData('page')['props']['dailyPlans'];
    $mobile = $this->withToken($set->apiTokenFor($this->actor))->getJson('/api/v1/mobile/operations')->assertOk()->assertJsonPath('data.as_of', '2026-12-31')->json('data.daily_plans');
    foreach ([$after, $mobile] as $rows) {
        $byId = collect($rows)->keyBy('id');
        expect($byId->where('late', true))->toHaveCount(2)
            ->and((int) $byId[$plans[0]->id]['balance'])->toBe(80)
            ->and((int) $byId[$plans[1]->id]['balance'])->toBe(55);
    }
    $this->travelBack();
});
