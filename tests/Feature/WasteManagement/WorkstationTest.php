<?php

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

test('planning controls match write permissions', function () {
    $url = route('waste-management.hauling-plans.index');
    $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->where('canCreatePlan', false));
    $this->post(route('waste-management.hauling-plans.store'), [])->assertForbidden();
    $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('decisions', null));
    $this->actingAs($this->set->coordinatorA)->get($url)->assertOk()->assertInertia(fn ($p) => $p->where('canCreatePlan', true));
});

test('decision totals precede preview and exclude self and unrelated modules', function () {
    $actor = $this->actor->id;
    $rows = WasteRecord::factory()->count(8)->create(['created_by' => $actor, 'submitted_by' => $actor, 'submitted_at' => now()->subDay(), 'status' => 'pending_review']);
    \App\Models\FabaMovement::factory()->count(2)->create(['created_by' => $actor, 'submitted_by' => $actor, 'submitted_at' => now(), 'approval_status' => 'pending_approval', 'movement_type' => 'production']);
    $this->actingAs($this->set->supervisorA)->get(route('dashboard'))->assertOk()->assertInertia(fn ($p) => $p->where('decisions.counts.all', 10)->where('decisions.counts.faba', 2)->has('decisions.items', 4));
    $this->get(route('dashboard', ['review' => 'faba']))->assertInertia(fn ($p) => $p->has('decisions.items', 2));
    $record = $rows->first();
    $this->from(route('waste-management.records.show', [$record->id, 'review' => 'all', 'report' => '2026-10']))->post(route('waste-management.records.approve', $record))->assertRedirect(route('dashboard', ['review' => 'all', 'review_page' => 1, 'month' => '2026-10']).'#decisions');
    $this->get(route('dashboard', ['review' => 'all']))->assertInertia(fn ($p) => $p->where('decisions.counts.all', 9)->has('decisions.items', 9));
    $rows->last()->update(['submitted_by' => $this->set->coordinatorA->id]);
    $this->actingAs($this->set->coordinatorA)->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('decisions.counts.all', 6)->where('decisions.counts.faba', 0));
});

test('calendar submission returns to the calendar and reaches only the independent reviewer', function () {
    $owner = $this->set->coordinatorA;
    $record = WasteRecord::factory()->approved()->create(['created_by' => $this->actor->id, 'quantity' => 50, 'unit' => 'kg', 'date' => today()->subDays(2)]);
    $url = route('waste-management.hauling-plans.store', ['calendar' => 1]);
    $this->actingAs($owner)->post($url, [
        'planned_date' => today()->addDay()->toDateString(),
        'items' => [['waste_record_id' => $record->id, 'quantity' => 20]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('waste-management.hauling-plans.index'));
    $this->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('decisions.counts.hauling', 0));
    $this->actingAs($this->set->supervisorA)->get(route('dashboard', ['review' => 'hauling']))->assertOk()->assertInertia(fn ($p) => $p
        ->where('decisions.counts.hauling', 1)->where('decisions.items.0.title', $record->record_number)
        ->where('decisions.items.0.kind', 'hauling-plans')->where('decisions.items.0.author', $owner->name));
    $this->actingAs($this->set->supervisorB)->get(route('dashboard'))->assertInertia(fn ($p) => $p->where('decisions.counts.hauling', 0));
});

test('review page is clamped, keeps the oldest first and does not count locked period movements', function () {
    $actor = $this->actor->id;
    WasteRecord::factory()->count(16)->create(['created_by' => $actor, 'submitted_by' => $actor, 'submitted_at' => now(), 'status' => 'pending_review']);
    $oldest = WasteRecord::factory()->create(['created_by' => $actor, 'submitted_by' => $actor, 'submitted_at' => now()->subDays(3), 'status' => 'pending_review']);
    \App\Models\FabaMonthlyApproval::query()->create(['year' => 2026, 'month' => 4, 'status' => 'submitted', 'submitted_by' => $actor, 'submitted_at' => now()]);
    \App\Models\FabaMovement::factory()->create(['period_month' => 4, 'period_year' => 2026, 'transaction_date' => '2026-04-10', 'created_by' => $actor, 'submitted_by' => $actor, 'approval_status' => 'pending_approval', 'movement_type' => 'production']);
    $this->actingAs($this->set->supervisorA)->get(route('dashboard', ['review' => 'b3']))->assertInertia(fn ($p) => $p->where('decisions.items.0.id', $oldest->id)->has('decisions.items', 15));
    $this->get(route('dashboard', ['review' => 'b3', 'review_page' => 10]))->assertInertia(fn ($p) => $p->where('decisions.page', 2)->has('decisions.items', 2));
    $this->get(route('dashboard', ['review' => 'faba']))->assertInertia(fn ($p) => $p->where('decisions.counts.faba', 1)->where('decisions.items.0.kind', 'period')->where('decisions.items.0.title', 'April 2026'));
});
