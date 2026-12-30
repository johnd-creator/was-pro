<?php

use App\Exceptions\OperationalConflict;
use App\Models\OperationalAuditLog;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\WasteHauling;
use App\Models\WasteHaulingPlan;
use App\Models\WasteRecord;
use App\Services\HaulingPlans;
use App\Services\TenantService;
use Inertia\Testing\AssertableInertia;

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

function haulingPlan($test, string $quantity = '80.00'): WasteHaulingPlan
{
    return WasteHaulingPlan::create(['waste_record_id' => $test->record->id, 'planned_date' => now()->addDays(2)->toDateString(), 'quantity' => $quantity, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $test->creator->id, 'submitted_by' => $test->creator->id, 'submitted_at' => now()]);
}

function haulingActual($test, ?WasteHaulingPlan $plan, string $quantity = '30.00'): WasteHauling
{
    return WasteHauling::create(['waste_record_id' => $test->record->id, ...($plan ? ['waste_hauling_plan_id' => $plan->id] : []), 'hauling_date' => now()->toDateString(), 'quantity' => $quantity, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $test->creator->id, 'submitted_by' => $test->creator->id, 'submitted_at' => now()]);
}

function planRoute($test, string $action, ?WasteHaulingPlan $plan = null): string
{
    return route('waste-management.hauling-plans.'.$action, [...($plan ? ['wasteHaulingPlan' => $plan->id] : []), 'organization_id' => $test->organization->id]);
}

test('approved plans reserve capacity without posting outgoing stock and partial actuals do not double count', function () {
    $plan = haulingPlan($this);
    expect($this->record->getRemainingQuantity())->toBe(100.0)->and($this->record->getReservedHaulingQuantity())->toBe(80.0);
    $this->actingAs($this->supervisor);
    expect($plan->approve($this->supervisor->id))->toBeTrue();
    expect($this->record->getRemainingQuantity())->toBe(100.0);
    $this->actingAs($this->creator);
    $actual = haulingActual($this, $plan);
    expect($this->record->getReservedHaulingQuantity())->toBe(80.0)->and($this->record->getRemainingQuantity())->toBe(100.0);
    $this->actingAs($this->supervisor);
    expect($actual->approve($this->supervisor->id))->toBeTrue();
    expect($this->record->getRemainingQuantity())->toBe(70.0)->and($this->record->getReservedHaulingQuantity())->toBe(80.0)
        ->and(app(HaulingPlans::class)->availableFor($this->record))->toBe(20.0);
    expect(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe(2)
        ->and(OperationalAuditLog::where('module', 'waste_haulings')->latest()->first()->details['after']['waste_hauling_plan_id'])->toBe($plan->id);
});

test('closure releases only unused remainder and is blocked while actual approvals are pending', function () {
    $legacy = haulingActual($this, null, '20.00');
    $this->actingAs($this->supervisor);
    $legacy->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    haulingActual($this, null, '10.00');
    $plan = haulingPlan($this, '50.00');
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $actual = haulingActual($this, $plan);
    $this->actingAs($this->supervisor);
    expect($this->record->getReservedHaulingQuantity())->toBe(80.0);
    expect(fn () => $plan->close($this->supervisor->id, 'Sisa tidak diperlukan'))->toThrow(OperationalConflict::class);
    $actual->approve($this->supervisor->id);
    $plan->refresh();
    expect($plan->close($this->supervisor->id, 'Sisa tidak diperlukan'))->toBeTrue();
    expect($this->record->getRemainingQuantity())->toBe(50.0)->and($this->record->getReservedHaulingQuantity())->toBe(60.0)
        ->and(app(HaulingPlans::class)->availableFor($this->record))->toBe(40.0);
});

test('feature toggle does not release commitments and old schema is compatible', function () {
    config(['hauling-plans.enabled' => false]);
    $this->get(planRoute($this, 'index'))->assertNotFound();
    $this->tenants->switchToSchema($this->organization->schema_name);
    (require database_path('migrations/tenant/2026_12_30_072458_create_hauling_plan_claims_table.php'))->down();
    $migration = require database_path('migrations/tenant/2026_11_11_100000_create_waste_hauling_plans.php');
    $migration->down();
    expect(app(HaulingPlans::class)->installed())->toBeFalse();
    $legacy = haulingActual($this, null);
    expect($this->record->getReservedHaulingQuantity())->toBe(30.0);
    $migration->up();
    expect($legacy->fresh()->waste_hauling_plan_id)->toBeNull();
    $plan = haulingPlan($this, '50.00');
    expect(app(HaulingPlans::class)->enabled())->toBeFalse()->and($this->record->getReservedHaulingQuantity())->toBe(80.0);
    expect(fn () => $migration->down())->toThrow(RuntimeException::class);
});

test('model guards prevent oversubscription editing deletion and record changes', function () {
    $plan = haulingPlan($this);
    expect(fn () => haulingPlan($this, '21.00'))->toThrow(OperationalConflict::class);
    expect(fn () => haulingActual($this, null, '21.00'))->toThrow(OperationalConflict::class);
    expect(fn () => $plan->update(['quantity' => '90.00']))->toThrow(OperationalConflict::class);
    $plan->refresh();
    expect(fn () => $plan->delete())->toThrow(OperationalConflict::class);
    expect(fn () => $plan->forceFill(['deleted_at' => now()])->save())->toThrow(OperationalConflict::class);
    $plan->refresh();
    expect(fn () => $this->record->update(['quantity' => '90.00']))->toThrow(OperationalConflict::class);
    $this->record->refresh();
    expect(fn () => $this->record->delete())->toThrow(OperationalConflict::class);
});

test('linked actual budgets approval separation and irreversible posting are enforced', function () {
    $plan = haulingPlan($this);
    expect(fn () => $plan->approve($this->creator->id))->toThrow(OperationalConflict::class);
    $plan->refresh();
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $actual = haulingActual($this, $plan, '60.00');
    expect(fn () => haulingActual($this, $plan, '21.00'))->toThrow(OperationalConflict::class);
    expect(fn () => $actual->approve($this->creator->id))->toThrow(OperationalConflict::class);
    $actual->refresh();
    expect(fn () => $actual->reject($this->creator->id, 'Tarik'))->toThrow(OperationalConflict::class);
    $actual->refresh();
    expect(fn () => $actual->update(['waste_hauling_plan_id' => null]))->toThrow(OperationalConflict::class);
    $actual->refresh();
    $this->actingAs($this->supervisor);
    $actual->approve($this->supervisor->id);
    expect(fn () => $actual->delete())->toThrow(OperationalConflict::class);
    expect(fn () => $actual->update(['status' => 'cancelled']))->toThrow(OperationalConflict::class);
});

test('http plan submission rejects invalid precision and self approval then supervisor posts plan only', function () {
    $payload = ['waste_record_id' => $this->record->id, 'planned_date' => now()->addWeek()->toDateString(), 'quantity' => '40.00'];
    $this->post(planRoute($this, 'store'), [...$payload, 'quantity' => '0.001'])->assertSessionHasErrors('quantity');
    $this->post(planRoute($this, 'store'), $payload)->assertRedirect()->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $plan = WasteHaulingPlan::firstOrFail();
    $this->post(planRoute($this, 'approve', $plan))->assertSessionHas('error');
    $this->actingAs($this->supervisor)->post(planRoute($this, 'approve', $plan))->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($plan->fresh()->status)->toBe('approved')->and($this->record->getRemainingQuantity())->toBe(100.0);
    $this->get(planRoute($this, 'show', $plan))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('waste-management/hauling-plans/Show')->where('plan.remaining_plan_quantity', 40)->where('plan.approved_actual_quantity', 0));
});

test('http linked realization uses plan budget not unplanned headroom', function () {
    $plan = haulingPlan($this, '100.00');
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $url = route('waste-management.haulings.store', ['organization_id' => $this->organization->id]);
    $this->post($url, ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => '30.00'])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $actual = WasteHauling::firstOrFail();
    expect($actual->waste_hauling_plan_id)->toBe($plan->id);
    $this->actingAs($this->supervisor)->post(route('waste-management.haulings.approve', ['wasteHauling' => $actual->id, 'organization_id' => $this->organization->id]))->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($this->record->getRemainingQuantity())->toBe(70.0)->and($this->record->getReservedHaulingQuantity())->toBe(100.0);
});

test('web idempotency replays identical plan and actual submissions and rejects changed payloads', function () {
    $payload = ['waste_record_id' => $this->record->id, 'planned_date' => now()->toDateString(), 'quantity' => '40.00'];
    $headers = ['Idempotency-Key' => 'plan-create-test'];
    $url = planRoute($this, 'store');
    $this->post($url, $payload, $headers)->assertSessionHas('success');
    $this->post($url, $payload, $headers)->assertHeader('Idempotency-Replayed', 'true');
    $this->post($url, [...$payload, 'quantity' => '41.00'], $headers)->assertSessionHas('error');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(1);
    $plan = WasteHaulingPlan::firstOrFail();
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $payload = ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => '10.00'];
    $url = route('waste-management.haulings.store', ['organization_id' => $this->organization->id]);
    $headers = ['Idempotency-Key' => 'actual-create-test'];
    $this->post($url, $payload, $headers)->assertSessionHas('success');
    $this->post($url, $payload, $headers)->assertHeader('Idempotency-Replayed', 'true');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHauling::count())->toBe(1)->and(OperationalAuditLog::where('module', 'waste_haulings')->count())->toBe(1);
});

test('non-superadmin cannot view submit or realize another owners plan', function () {
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->tenants->switchToPublic();
    $operator = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => Role::where('slug', 'operator')->value('id'), 'is_super_admin' => false, 'email_verified_at' => now()]);
    $this->actingAs($operator);
    $this->get(planRoute($this, 'show', $plan))->assertForbidden();
    $this->post(planRoute($this, 'store'), ['waste_record_id' => $this->record->id, 'planned_date' => now()->toDateString(), 'quantity' => 1])->assertForbidden();
    $this->post(route('waste-management.haulings.store', ['organization_id' => $this->organization->id]), ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => 1])->assertForbidden();
    $this->get(planRoute($this, 'index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('plans', 0)->has('records', 0));
    $this->post(planRoute($this, 'approve', $plan))->assertForbidden();
    $this->post(planRoute($this, 'close', $plan), ['closure_reason' => 'Unauthorized'])->assertForbidden();
});

test('selected tenant rejects foreign plan identifiers and numbers actuals for selected organization', function () {
    $foreignPlan = haulingPlan($this);
    $this->tenants->switchToPublic();
    $other = Organization::factory()->create();
    $this->tenants->createSchema($other->schema_name);
    $this->tenants->runMigrationsForTenant($other->schema_name, 'database/migrations/tenant');
    $this->tenants->switchToSchema($other->schema_name);
    $record = WasteRecord::factory()->approved()->create(['quantity' => 100, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    $url = route('waste-management.haulings.store', ['organization_id' => $other->id]);
    $payload = ['waste_record_id' => $record->id, 'waste_hauling_plan_id' => $foreignPlan->id, 'hauling_date' => now()->toDateString(), 'quantity' => 10];
    $this->post($url, $payload)->assertSessionHasErrors('waste_hauling_plan_id');
    unset($payload['waste_hauling_plan_id']);
    $this->post($url, $payload)->assertSessionHas('success');
    $this->tenants->switchToSchema($other->schema_name);
    expect(WasteHauling::firstOrFail()->hauling_number)->toStartWith('WH-'.$other->code.'-');
    $this->get(route('waste-management.hauling-plans.show', ['wasteHaulingPlan' => $foreignPlan->id, 'organization_id' => $other->id]))->assertNotFound();
});

test('rejecting or cancelling actual releases plan budget but not plan allocation', function (string $action) {
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $actual = haulingActual($this, $plan);
    $this->actingAs($this->supervisor);
    $action === 'reject' ? $actual->reject($this->supervisor->id, 'Bukti salah') : $actual->cancel();
    expect($this->record->getReservedHaulingQuantity())->toBe(80.0)
        ->and(app(HaulingPlans::class)->availableFor($this->record, $plan->id))->toBe(80.0)
        ->and($this->record->getRemainingQuantity())->toBe(100.0);
})->with(['reject', 'cancel']);

test('rejected plan releases capacity and displays zero remaining allocation', function () {
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->reject($this->supervisor->id, 'Tidak diperlukan');
    expect($this->record->getReservedHaulingQuantity())->toBe(0.0);
    $this->get(planRoute($this, 'show', $plan))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('plan.remaining_plan_quantity', 0));
});

test('new actual date must be within incoming and explicit server reference dates and quantities retain precision', function () {
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    expect(fn () => haulingActual($this, $plan, '0.001'))->toThrow(OperationalConflict::class);
    $url = route('waste-management.haulings.store', ['organization_id' => $this->organization->id]);
    foreach ([now()->addDay()->toDateString(), $this->record->date->subDay()->toDateString()] as $date) {
        $this->post($url, ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => $date, 'quantity' => '1.00'])->assertSessionHas('error');
    }
    $this->get(route('waste-management.haulings.create', ['waste_record' => $this->record->id, 'organization_id' => $this->organization->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('actualDateLimit', today()->toDateString())->where('actualDateTimezone', config('app.timezone')));
});

test('missing plan schema remains unavailable even with feature enabled', function () {
    (require database_path('migrations/tenant/2026_12_30_072458_create_hauling_plan_claims_table.php'))->down();
    $migration = require database_path('migrations/tenant/2026_11_11_100000_create_waste_hauling_plans.php');
    $migration->down();
    expect(app(HaulingPlans::class)->enabled())->toBeFalse();
    $this->get(planRoute($this, 'index'))->assertNotFound();
    $this->get(route('waste-management.haulings.index', ['organization_id' => $this->organization->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('plansEnabled', false));
    $this->post(planRoute($this, 'store'), ['waste_record_id' => $this->record->id, 'planned_date' => now()->toDateString(), 'quantity' => 1])->assertForbidden();
});

test('historical balance counts actual approved date not the later planned date', function () {
    $this->record->update(['date' => today()->subDays(10)->toDateString()]);
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $actual = haulingActual($this, $plan);
    $this->actingAs($this->supervisor);
    $actual->approve($this->supervisor->id);
    $service = app(\App\Services\WasteBalanceService::class);
    $before = $service->report($this->supervisor, today()->subDays(10)->toDateString(), today()->subDay()->toDateString());
    $current = $service->report($this->supervisor, today()->subDays(10)->toDateString(), today()->toDateString());
    expect($before['totals'][0]['outgoing'])->toBe(0.0)->and($current['totals'][0]['outgoing'])->toBe(30.0);
});

function runPlanWorkers(array $requests, bool $handover = false): array
{
    $directory = storage_path('framework/testing/race-'.\Illuminate\Support\Str::uuid());
    mkdir($directory, 0777, true);
    $workers = [];
    try {
        foreach ($requests as $index => $request) {
            $input = array_merge($request, ['ready' => $directory.'/ready-'.$index, 'go' => $directory.'/go']);
            file_put_contents($directory.'/input-'.$index.'.json', json_encode($input, JSON_THROW_ON_ERROR));
            $worker = new \Symfony\Component\Process\Process([PHP_BINARY, base_path('tests/Fixtures/operational-worker.php'), $directory.'/input-'.$index.'.json'], base_path(), ['WASTE_HAULING_PLANS_ENABLED' => 'true', 'WASTE_PLAN_HANDOVER_ENABLED' => $handover ? 'true' : 'false'], timeout: 35);
            $worker->start();
            $workers[] = $worker;
        }
        $deadline = microtime(true) + 15;
        do {
            $ready = count(glob($directory.'/ready-*')) === count($workers);
            if (! $ready && microtime(true) > $deadline) {
                throw new RuntimeException('Workers failed to reach barrier: '.implode('\n', array_map(fn (\Symfony\Component\Process\Process $worker): string => $worker->getErrorOutput().$worker->getOutput(), $workers)));
            }
            usleep(10000);
        } while (! $ready);
        touch($directory.'/go');
        $results = array_map(function (\Symfony\Component\Process\Process $worker): array {
            $worker->wait();
            expect($worker->getExitCode())->toBe(0, $worker->getErrorOutput());
            try {
                return json_decode($worker->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new RuntimeException('Invalid worker output: '.$worker->getOutput().' STDERR: '.$worker->getErrorOutput(), previous: $exception);
            }
        }, $workers);
        expect(max(array_column($results, 'started')))->toBeLessThan(min(array_column($results, 'finished')));

        return $results;
    } finally {
        foreach ($workers as $worker) {
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
        foreach (glob($directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
}

test('parallel plan submissions cannot allocate the same incoming capacity', function () {
    \Illuminate\Support\Facades\DB::unprepared('CREATE FUNCTION plan_delay() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN PERFORM pg_sleep(1); RETURN NEW; END $$; CREATE TRIGGER plan_delay BEFORE INSERT ON waste_hauling_plans FOR EACH ROW EXECUTE FUNCTION plan_delay()');
    $request = ['url' => planRoute($this, 'store'), 'web_actor' => $this->creator->id, 'body' => ['waste_record_id' => $this->record->id, 'planned_date' => now()->toDateString(), 'quantity' => '60.00']];
    $this->tenants->switchToPublic();
    $results = runPlanWorkers([$request, $request]);
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(1)->and($this->record->getReservedHaulingQuantity())->toBe(60.0)
        ->and(count(array_filter(array_column($results, 'error'))))->toBe(1);
});

test('parallel linked actual submissions cannot exceed remaining plan budget', function () {
    $plan = haulingPlan($this, '50.00');
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    \Illuminate\Support\Facades\DB::unprepared('CREATE FUNCTION actual_delay() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN PERFORM pg_sleep(1); RETURN NEW; END $$; CREATE TRIGGER actual_delay BEFORE INSERT ON waste_haulings FOR EACH ROW EXECUTE FUNCTION actual_delay()');
    $request = ['url' => route('waste-management.haulings.store', ['organization_id' => $this->organization->id]), 'web_actor' => $this->creator->id, 'body' => ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => '30.00']];
    $this->tenants->switchToPublic();
    $results = runPlanWorkers([$request, $request]);
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHauling::count())->toBe(1)->and($this->record->getReservedHaulingQuantity())->toBe(50.0)
        ->and(count(array_filter(array_column($results, 'error'))))->toBe(1);
});

test('failed audit write rolls back newly allocated plan', function () {
    $this->mock(\App\Services\OperationalAuditService::class)->shouldReceive('record')->once()->andThrow(new RuntimeException('audit unavailable'));
    expect(fn () => haulingPlan($this))->toThrow(RuntimeException::class, 'audit unavailable');
    expect(WasteHaulingPlan::count())->toBe(0)->and($this->record->getReservedHaulingQuantity())->toBe(0.0);
});

test('restoring a pending plan rechecks current allocation capacity', function () {
    $plan = haulingPlan($this, '80.00');
    \Illuminate\Support\Facades\DB::table('waste_hauling_plans')->where('id', $plan->id)->update(['deleted_at' => now()]);
    haulingPlan($this, '40.00');
    $deleted = WasteHaulingPlan::withTrashed()->findOrFail($plan->id);
    expect(fn () => $deleted->restore())->toThrow(OperationalConflict::class);
    expect($deleted->fresh()->deleted_at)->not->toBeNull();
});

test('linked date limit explicitly uses server day at a browser day boundary', function () {
    $this->travelTo(\Carbon\Carbon::parse('2026-11-11 23:30:00', 'UTC'));
    try {
        $plan = haulingPlan($this);
        $this->actingAs($this->supervisor);
        $plan->approve($this->supervisor->id);
        $this->actingAs($this->creator);
        $this->get(route('waste-management.haulings.create', ['waste_record' => $this->record->id, 'organization_id' => $this->organization->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('actualDateLimit', '2026-11-11')->where('actualDateTimezone', 'UTC'));
        $this->post(route('waste-management.haulings.store', ['organization_id' => $this->organization->id]), ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => '2026-11-12', 'quantity' => 1])->assertSessionHas('error', 'Tanggal realisasi tidak boleh setelah 2026-11-11 (UTC).');
    } finally {
        $this->travelBack();
    }
});

test('plan submission notifications and audit viewer retain scoped plan history', function () {
    config(['operational-inbox.enabled' => true]);
    $this->post(planRoute($this, 'store'), ['waste_record_id' => $this->record->id, 'planned_date' => now()->toDateString(), 'quantity' => 10])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $plan = WasteHaulingPlan::firstOrFail();
    expect(\App\Models\OperationalNotification::where('resource_type', 'waste_hauling_plan')->where('recipient_id', $this->supervisor->id)->count())->toBe(1);
    $response = $this->actingAs($this->supervisor)->get(route('waste-management.notifications.index', ['organization_id' => $this->organization->id]));
    $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('notifications.0.source_url', planRoute($this, 'show', $plan)));
    $this->get(route('waste-management.audit.index', ['organization_id' => $this->organization->id, 'module' => 'waste_hauling_plans']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 1)->where('entries.0.after.waste_record_id', $this->record->id));
    config(['hauling-plans.enabled' => false]);
    $this->get(route('waste-management.notifications.index', ['organization_id' => $this->organization->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('notifications', 0));
});

test('api submits and approves linked actual without double reservation', function () {
    $plan = haulingPlan($this, '100.00');
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $token = \Illuminate\Support\Str::random(40);
    \App\Models\ApiToken::create(['user_id' => $this->creator->id, 'name' => 'Plan actual test', 'token' => hash('sha256', $token)]);
    $this->withToken($token);
    $url = route('api.v1.waste-haulings.store', ['organization_id' => $this->organization->id]);
    $payload = ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => '25.00'];
    $this->postJson($url, $payload, ['Idempotency-Key' => 'api-plan-actual'])->assertCreated()->assertJsonPath('data.waste_hauling_plan_id', $plan->id);
    $this->postJson($url, $payload, ['Idempotency-Key' => 'api-plan-actual'])->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHauling::count())->toBe(1)->and($this->record->getReservedHaulingQuantity())->toBe(100.0);
    $actual = WasteHauling::firstOrFail();
    $token = \Illuminate\Support\Str::random(40);
    \App\Models\ApiToken::create(['user_id' => $this->supervisor->id, 'name' => 'Plan actual reviewer', 'token' => hash('sha256', $token)]);
    $this->actingAs($this->supervisor)->withToken($token);
    $this->postJson(route('api.v1.waste-haulings.approve', ['wasteHauling' => $actual->id, 'organization_id' => $this->organization->id]))->assertOk();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($this->record->getRemainingQuantity())->toBe(75.0);
});

test('plan rollback takes the normal writer transaction lock before checking emptiness and holds it through both ddl changes', function () {
    $queries = [];
    \Illuminate\Support\Facades\DB::listen(function (\Illuminate\Database\Events\QueryExecuted $event) use (&$queries): void {
        $queries[] = ['sql' => strtolower($event->sql), 'level' => $event->connection->transactionLevel()];
    });
    (require database_path('migrations/tenant/2026_12_30_072458_create_hauling_plan_claims_table.php'))->down();
    $migration = require database_path('migrations/tenant/2026_11_11_100000_create_waste_hauling_plans.php');
    $migration->down();
    $lock = collect($queries)->search(fn ($query) => str_contains($query['sql'], 'pg_advisory_xact_lock') && str_contains($query['sql'], ':operations'));
    $empty = collect($queries)->search(fn ($query) => str_contains($query['sql'], 'select exists') && str_contains($query['sql'], 'waste_hauling_plans'));
    $alter = collect($queries)->search(fn ($query) => str_contains($query['sql'], 'alter table') && str_contains($query['sql'], 'waste_haulings'));
    $drop = collect($queries)->search(fn ($query) => str_contains($query['sql'], 'drop table') && str_contains($query['sql'], 'waste_hauling_plans'));
    expect($lock)->not->toBeFalse()->and($empty)->not->toBeFalse()->and($alter)->not->toBeFalse()->and($drop)->not->toBeFalse();
    expect($lock)->toBeLessThan($empty)->and($empty)->toBeLessThan($alter)->and($alter)->toBeLessThan($drop);
    foreach ([$lock, $empty, $alter, $drop] as $index) {
        expect($queries[$index]['level'])->toBeGreaterThan(0);
    }
    expect(\Illuminate\Support\Facades\DB::transactionLevel())->toBe(0)->and(app(HaulingPlans::class)->installed())->toBeFalse();
});

test('scoped Jakarta day changes at WIB midnight without changing global or legacy dates', function (string $utc, string $day) {
    config(['hauling-plans.timezone' => 'Asia/Jakarta']);
    $this->record->update(['date' => '2026-11-01']);
    $this->travelTo(\Carbon\Carbon::parse($utc, 'UTC'));
    try {
        expect(config('app.timezone'))->toBe('UTC')->and(app(HaulingPlans::class)->actualDateLimit())->toBe($day);
        $plan = haulingPlan($this);
        $this->actingAs($this->supervisor);
        $plan->approve($this->supervisor->id);
        $this->actingAs($this->creator);
        $this->get(route('waste-management.haulings.create', ['waste_record' => $this->record->id, 'organization_id' => $this->organization->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('actualDateLimit', $day)->where('actualDateTimezone', 'Asia/Jakarta'));
        $url = route('waste-management.haulings.store', ['organization_id' => $this->organization->id]);
        $payload = ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => $day, 'quantity' => '1.00'];
        $this->post($url, $payload)->assertSessionHas('success');
        $tomorrow = \Carbon\Carbon::parse($day)->addDay()->toDateString();
        $this->post($url, [...$payload, 'hauling_date' => $tomorrow])->assertSessionHas('error', 'Tanggal realisasi tidak boleh setelah '.$day.' (Asia/Jakarta).');
        $this->tenants->switchToSchema($this->organization->schema_name);
        $token = \Illuminate\Support\Str::random(40);
        \App\Models\ApiToken::create(['user_id' => $this->creator->id, 'name' => 'Timezone test', 'token' => hash('sha256', $token)]);
        $this->withToken($token)->postJson(route('api.v1.waste-haulings.store', ['organization_id' => $this->organization->id]), $payload)->assertCreated()->assertJsonPath('data.actual_date_limit', $day)->assertJsonPath('data.actual_date_timezone', 'Asia/Jakarta');
        $this->tenants->switchToSchema($this->organization->schema_name);
        $legacy = WasteHauling::create(['waste_record_id' => $this->record->id, 'hauling_date' => $tomorrow, 'quantity' => 1, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $this->creator->id]);
        expect($legacy->waste_hauling_plan_id)->toBeNull()->and($legacy->hauling_date->toDateString())->toBe($tomorrow);
        config(['hauling-plans.timezone' => null]);
        expect(app(HaulingPlans::class)->timezone())->toBe('UTC')->and(app(HaulingPlans::class)->actualDateLimit())->toBe(substr($utc, 0, 10));
    } finally {
        $this->travelBack();
    }
})->with([
    ['2026-11-11 16:59:59', '2026-11-11'],
    ['2026-11-11 17:00:00', '2026-11-12'],
    ['2026-11-11 23:59:59', '2026-11-12'],
    ['2026-11-12 00:00:00', '2026-11-12'],
]);

test('enabled lifecycle records incoming plan partial actual closure and scoped inbox audit over HTTP', function () {
    config(['hauling-plans.timezone' => 'Asia/Jakarta', 'operational-inbox.enabled' => true]);
    $params = ['organization_id' => $this->organization->id];
    $this->post(route('waste-management.records.store', $params), ['date' => today()->toDateString(), 'waste_type_id' => $this->record->waste_type_id, 'quantity' => 100, 'unit' => 'kg'])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $record = WasteRecord::where('id', '!=', $this->record->id)->firstOrFail();
    $this->post(route('waste-management.records.submit', [$record->id, ...$params]))->assertSessionHas('success');
    $this->actingAs($this->supervisor)->post(route('waste-management.records.approve', [$record->id, ...$params]))->assertSessionHas('success');
    $this->actingAs($this->creator)->post(planRoute($this, 'store'), ['waste_record_id' => $record->id, 'planned_date' => today()->addDays(2)->toDateString(), 'quantity' => 80])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $plan = WasteHaulingPlan::firstOrFail();
    $this->actingAs($this->supervisor)->post(planRoute($this, 'approve', $plan))->assertSessionHas('success');
    $this->actingAs($this->creator)->post(route('waste-management.haulings.store', $params), ['waste_record_id' => $record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => app(HaulingPlans::class)->actualDateLimit(), 'quantity' => 30])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $actual = WasteHauling::firstOrFail();
    expect($actual->document_number)->toBeNull()->and($actual->attachment_path)->toBeNull();
    $this->actingAs($this->supervisor)->post(planRoute($this, 'close', $plan), ['closure_reason' => 'Sisa tidak diperlukan'])->assertSessionHas('error');
    $this->post(route('waste-management.haulings.approve', [$actual->id, ...$params]))->assertSessionHas('success');
    $this->post(planRoute($this, 'close', $plan), [])->assertSessionHasErrors('closure_reason');
    $this->post(planRoute($this, 'close', $plan), ['closure_reason' => 'Sisa tidak diperlukan'])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($plan->fresh()->status)->toBe('closed')->and($record->getRemainingQuantity())->toBe(70.0)->and(app(HaulingPlans::class)->availableFor($record))->toBe(70.0);
    expect(\App\Models\OperationalNotification::count())->toBe(6);
    expect(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe(3);
    $this->actingAs($this->creator)->get(route('waste-management.notifications.index', $params))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('available', true)->has('notifications', 3));
    $this->actingAs($this->supervisor)->get(route('waste-management.audit.index', [...$params, 'module' => 'waste_hauling_plans']))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 3));
});

test('plan picker supplies waste type metadata only for approved records within operator access', function () {
    $this->tenants->switchToPublic();
    $operator = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => Role::where('slug', 'operator')->value('id'), 'is_super_admin' => false, 'email_verified_at' => now()]);
    $this->actingAs($operator);
    $this->tenants->switchToSchema($this->organization->schema_name);
    $own = WasteRecord::factory()->approved()->create(['created_by' => $operator->id, 'quantity' => 25, 'unit' => 'kg']);
    WasteRecord::factory()->draft()->create(['created_by' => $operator->id]);
    $type = $own->wasteType;

    $this->get(planRoute($this, 'index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('waste-management/hauling-plans/Index')
        ->has('records', 1)
        ->where('records.0.id', $own->id)
        ->where('records.0.waste_type_id', $type->id)
        ->where('records.0.waste_type.name', $type->name)
        ->where('records.0.waste_type.code', $type->code)
        ->where('records.0.available_quantity', 25)
        ->where('records.0.remaining_quantity', 25));
});

test('http plan over-allocation explains the batch limit and saves no plan or audit', function () {
    haulingPlan($this, '60.00');
    $auditCount = OperationalAuditLog::where('module', 'waste_hauling_plans')->count();
    $payload = ['waste_record_id' => $this->record->id, 'planned_date' => now()->addWeek()->toDateString(), 'quantity' => '40.01'];
    $this->post(planRoute($this, 'store'), $payload)->assertSessionHas('error', fn ($message) => str_contains($message, '40,00 kg') && str_contains($message, $this->record->record_number));
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(1)
        ->and(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe($auditCount)
        ->and($this->record->getRemainingQuantity())->toBe(100.0);
    $this->post(planRoute($this, 'store'), [...$payload, 'quantity' => '40.00'])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(2)
        ->and(app(HaulingPlans::class)->availableFor($this->record))->toBe(0.0)
        ->and($this->record->getRemainingQuantity())->toBe(100.0);
});

test('invalid plan quantities return field warnings without creating operational rows', function (mixed $quantity) {
    $this->post(planRoute($this, 'store'), ['waste_record_id' => $this->record->id, 'planned_date' => now()->addWeek()->toDateString(), 'quantity' => $quantity])->assertSessionHasErrors('quantity');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0)->and(WasteHauling::count())->toBe(0);
})->with(['empty' => '', 'zero' => '0', 'negative' => '-1', 'precision' => '1.001', 'non-numeric' => 'asal', 'too-large' => '10000000000']);

test('plan picker exposes the record entry date for period selection', function () {
    $this->get(planRoute($this, 'index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('waste-management/hauling-plans/Index')
        ->where('records.0.id', $this->record->id)
        ->where('records.0.date', $this->record->date->toDateString()));
});

test('pending plans are visible in alerts and dashboard to a separate reviewer across reporting months', function () {
    $plan = haulingPlan($this);
    $plan->forceFill(['submitted_at' => now()->subMonths(3)])->saveQuietly();
    $this->actingAs($this->supervisor);
    $alerts = app(\App\Services\OperationalAlerts::class)->summary($this->supervisor, $this->organization, now()->format('Y-m'));
    expect($alerts['summary']['pending_hauling_plans_count'])->toBe(1);
    $item = collect($alerts['alerts'])->firstWhere('id', 'hauling_plan_'.$plan->id);
    expect($item['source_url'])->toContain($plan->id)->toContain('organization_id='.$this->organization->id);
    $dashboard = app(\App\Services\UnifiedDashboardService::class)->getUnifiedData($this->organization);
    expect(collect($dashboard['hauling_attention_tasks'])->pluck('id')->all())->toContain('hauling_plan_'.$plan->id);
    $this->get(route('waste-management.haulings.pending-approval', ['organization_id' => $this->organization->id]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('pendingPlans', 1)->where('pendingPlans.0.id', 'hauling_plan_'.$plan->id)->has('haulings', 0));
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($plan->fresh()->status)->toBe('pending_approval');
});

test('plan alerts exclude self review approved plans and users without review permission', function () {
    $plan = haulingPlan($this);
    $service = app(\App\Services\OperationalAlerts::class);
    expect($service->summary($this->creator, $this->organization, null)['summary']['pending_hauling_plans_count'])->toBe(0);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    expect($service->summary($this->supervisor, $this->organization, null)['summary']['pending_hauling_plans_count'])->toBe(0);
    $this->actingAs($this->creator);
    haulingPlan($this, '10.00');
    $role = Role::factory()->create();
    $operator = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role->id, 'is_super_admin' => false]);
    expect($service->summary($operator, $this->organization, null)['summary']['pending_hauling_plans_count'])->toBe(0);
    config(['hauling-plans.enabled' => false]);
    expect($service->summary($this->supervisor, $this->organization, null)['summary']['pending_hauling_plans_count'])->toBe(0);
});

test('plan alert queries stay in the selected tenant and tolerate tenants without plan tables', function () {
    haulingPlan($this);
    $other = Organization::factory()->create();
    $this->tenants->createSchema($other->schema_name);
    $this->tenants->switchToSchema($other->schema_name);
    expect(app(\App\Services\OperationalAlerts::class)->summary($this->supervisor, $other, null)['summary']['pending_hauling_plans_count'])->toBe(0);
    $this->tenants->runMigrationsForTenant($other->schema_name, 'database/migrations/tenant');
    $this->tenants->switchToSchema($other->schema_name);
    expect(app(\App\Services\OperationalAlerts::class)->summary($this->supervisor, $other, null)['summary']['pending_hauling_plans_count'])->toBe(0);
});

test('ordinary reviewer permission includes plans while a foreign organization user is denied', function () {
    $plan = haulingPlan($this);
    $role = Role::factory()->create();
    $permission = \App\Models\Permission::where('slug', 'waste_hauling.reject')->firstOrFail();
    $role->permissions()->sync([$permission->id]);
    $reviewer = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role->id, 'is_super_admin' => false]);
    $service = app(\App\Services\OperationalAlerts::class);
    expect($service->summary($reviewer, $this->organization, null)['summary']['pending_hauling_plans_count'])->toBe(1);
    $foreign = Organization::factory()->create();
    $foreignUser = User::factory()->create(['organization_id' => $foreign->id, 'role_id' => $role->id, 'is_super_admin' => false]);
    expect(fn () => $service->summary($foreignUser, $this->organization, null))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('one approved batch plan accepts repeated partial haulings until its budget is exhausted', function () {
    $plan = haulingPlan($this, '80.00');
    $this->actingAs($this->supervisor)->post(planRoute($this, 'approve', $plan))->assertSessionHas('success');
    $params = ['organization_id' => $this->organization->id];
    $actualIds = [];
    foreach (['30.00', '50.00'] as $quantity) {
        $this->actingAs($this->creator)->post(route('waste-management.haulings.store', $params), [
            'waste_record_id' => $this->record->id,
            'waste_hauling_plan_id' => $plan->id,
            'hauling_date' => app(HaulingPlans::class)->actualDateLimit(),
            'quantity' => $quantity,
        ])->assertSessionHas('success');
        $this->tenants->switchToSchema($this->organization->schema_name);
        $actualIds[] = WasteHauling::whereNotIn('id', $actualIds)->firstOrFail()->id;
    }
    expect($this->record->getRemainingQuantity())->toBe(100.0);
    $this->get(planRoute($this, 'show', $plan))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('plan.actuals', 2)->where('plan.pending_actual_quantity', 80)
        ->where('plan.remaining_plan_quantity', 0)->where('plan.abilities.can_realize', false));
    $this->post(route('waste-management.haulings.store', $params), [
        'waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id,
        'hauling_date' => app(HaulingPlans::class)->actualDateLimit(), 'quantity' => '0.01',
    ])->assertSessionHas('error');
    foreach ($actualIds as $id) {
        $this->actingAs($this->supervisor)->post(route('waste-management.haulings.approve', [$id, ...$params]))->assertSessionHas('success');
    }
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHauling::count())->toBe(2)->and($this->record->getRemainingQuantity())->toBe(20.0);
    $this->get(planRoute($this, 'show', $plan))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('plan.actuals', 2)->where('plan.approved_actual_quantity', 80)
        ->where('plan.pending_actual_quantity', 0)->where('plan.remaining_plan_quantity', 0));
});

function planOperationalUser($test, string $slug): User
{
    return User::factory()->create(['organization_id' => $test->organization->id, 'role_id' => Role::where('slug', $slug)->firstOrFail()->id, 'is_super_admin' => false, 'email_verified_at' => now()]);
}

test('operator realizes approved coordinator plan without broad permissions and supervisor approves each partial', function () {
    $coordinator = planOperationalUser($this, 'coordinator');
    $operator = planOperationalUser($this, 'operator');
    $supervisor = planOperationalUser($this, 'supervisor');
    $this->creator = $coordinator;
    $this->actingAs($coordinator);
    $plan = haulingPlan($this, '80.00');
    $params = ['organization_id' => $this->organization->id];
    $this->actingAs($operator)->get(planRoute($this, 'show', $plan))->assertForbidden();
    $this->actingAs($supervisor)->post(planRoute($this, 'approve', $plan))->assertSessionHas('success');
    $this->actingAs($operator);
    expect($operator->hasPermission('waste_hauling.view_all'))->toBeFalse();
    $this->get(planRoute($this, 'index'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('plans', 1)->has('records', 0)->where('plans.0.abilities.can_realize', true));
    $this->get(route('waste-management.haulings.index', $params))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('records', 1)->where('records.0.requires_plan', true)->where('records.0.available_quantity', 0));
    $this->get(route('waste-management.haulings.create', [...$params, 'waste_record' => $this->record->id, 'waste_hauling_plan_id' => $plan->id]))->assertOk();
    $this->get(route('waste-management.haulings.create', [...$params, 'waste_record' => $this->record->id]))->assertForbidden();
    $this->get(route('waste-management.haulings.create', [...$params, 'waste_record' => $this->record->id, 'waste_hauling_plan_id' => ['bad']]))->assertForbidden();
    $body = ['waste_record_id' => $this->record->id, 'hauling_date' => app(HaulingPlans::class)->actualDateLimit(), 'quantity' => 30];
    $this->post(route('waste-management.haulings.store', $params), $body)->assertForbidden();
    foreach ([30, 50] as $quantity) {
        $this->actingAs($operator)->post(route('waste-management.haulings.store', $params), [...$body, 'waste_hauling_plan_id' => $plan->id, 'quantity' => $quantity])->assertSessionHas('success');
        $this->tenants->switchToSchema($this->organization->schema_name);
        $actual = WasteHauling::pendingApproval()->firstOrFail();
        $this->post(route('waste-management.haulings.approve', [$actual->id, ...$params]))->assertForbidden();
        $this->actingAs($supervisor)->post(route('waste-management.haulings.approve', [$actual->id, ...$params]))->assertSessionHas('success');
    }
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($this->record->getRemainingQuantity())->toBe(20.0)->and(WasteHauling::where('created_by', $operator->id)->count())->toBe(2);
    $this->actingAs($operator)->post(route('waste-management.haulings.store', $params), [...$body, 'waste_hauling_plan_id' => $plan->id, 'quantity' => 0.01])->assertSessionHas('error');
});

test('shared coordinator plan never exposes other operators realization details and closes access when closed', function () {
    $coordinator = planOperationalUser($this, 'coordinator');
    $operator = planOperationalUser($this, 'operator');
    $this->creator = $coordinator;
    $this->actingAs($coordinator);
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($coordinator);
    $otherActual = haulingActual($this, $plan);
    $this->actingAs($this->supervisor);
    $otherActual->approve($this->supervisor->id);
    $this->actingAs($operator);
    $params = ['organization_id' => $this->organization->id];
    $this->get(planRoute($this, 'show', $plan))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('plan.actuals', 0)->where('plan.approved_actual_quantity', 30));
    $this->get(route('waste-management.haulings.index', $params))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('records.0.hauling_history', 0));
    $this->get(route('waste-management.haulings.show', [$otherActual->id, ...$params]))->assertForbidden();
    $this->get(route('waste-management.haulings.attachment', [$otherActual->id, ...$params]))->assertForbidden();
    $this->post(planRoute($this, 'close', $plan), ['closure_reason' => 'No access'])->assertForbidden();
    $this->actingAs($this->supervisor);
    $plan->close($this->supervisor->id, 'Completed');
    $this->actingAs($operator)->get(planRoute($this, 'show', $plan))->assertForbidden();
    $this->post(route('waste-management.haulings.store', $params), ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => 10])->assertForbidden();
});

test('operator sharing stays in the selected tenant and requires all operational permissions', function () {
    $this->creator = planOperationalUser($this, 'coordinator');
    $this->actingAs($this->creator);
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $operator = planOperationalUser($this, 'operator');
    $foreign = Organization::factory()->create();
    $this->tenants->createSchema($foreign->schema_name);
    $this->tenants->runMigrationsForTenant($foreign->schema_name, 'database/migrations/tenant');
    $foreignOperator = User::factory()->create(['organization_id' => $foreign->id, 'role_id' => $operator->role_id, 'is_super_admin' => false]);
    $this->actingAs($foreignOperator)->get(planRoute($this, 'show', $plan))->assertForbidden();
    $this->tenants->switchToSchema($this->organization->schema_name);
    $this->actingAs($operator);
    expect(app(HaulingPlans::class)->canOperatePlan($plan->id))->toBeTrue();
    $coordinatorRole = $this->creator->role;
    $coordinatorRole->update(['is_active' => false]);
    expect(app(HaulingPlans::class)->canOperatePlan($plan->id))->toBeFalse();
    $coordinatorRole->update(['is_active' => true]);
    $role = $operator->role;
    $role->permissions()->detach(\App\Models\Permission::where('slug', 'waste_hauling.create')->value('id'));
    $operator->unsetRelation('role');
    $this->get(planRoute($this, 'show', $plan))->assertForbidden();
});

test('parallel operator partials cannot exceed a shared coordinator plan budget', function () {
    $this->creator = planOperationalUser($this, 'coordinator');
    $operator = planOperationalUser($this, 'operator');
    $this->actingAs($this->creator);
    $this->post(planRoute($this, 'store'), ['waste_record_id' => $this->record->id, 'planned_date' => now()->toDateString(), 'quantity' => 50])->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $plan = WasteHaulingPlan::firstOrFail();
    $this->actingAs($this->supervisor)->post(planRoute($this, 'approve', $plan))->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    \Illuminate\Support\Facades\DB::unprepared('CREATE FUNCTION shared_actual_delay() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN PERFORM pg_sleep(1); RETURN NEW; END $$; CREATE TRIGGER shared_actual_delay BEFORE INSERT ON waste_haulings FOR EACH ROW EXECUTE FUNCTION shared_actual_delay()');
    $request = ['url' => route('waste-management.haulings.store', ['organization_id' => $this->organization->id]), 'web_actor' => $operator->id, 'body' => ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => now()->toDateString(), 'quantity' => '30.00']];
    $this->tenants->switchToPublic();
    $results = runPlanWorkers([$request, $request]);
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHauling::count())->toBe(1)->and(WasteHauling::first()->created_by)->toBe($operator->id)
        ->and(count(array_filter(array_column($results, 'error'))))->toBe(1)
        ->and($this->record->getRemainingQuantity())->toBe(100.0);
});

test('actual approval alerts include multiple old pending actuals once independently of plans and timestamps', function () {
    $first = haulingActual($this, null, '20.00');
    $first->forceFill(['submitted_at' => now()->subMonths(4)])->saveQuietly();
    $second = haulingActual($this, null, '20.00');
    $second->forceFill(['submitted_at' => null])->saveQuietly();
    $plan = haulingPlan($this, '30.00');
    $this->actingAs($this->supervisor);
    $service = app(\App\Services\OperationalAlerts::class);
    $result = $service->summary($this->supervisor, $this->organization, now()->format('Y-m'));
    expect($result['summary']['pending_hauling_approvals_count'])->toBe(2)->and($result['summary']['pending_hauling_plans_count'])->toBe(1);
    $alerts = collect($result['alerts'])->filter(fn ($a) => str_starts_with($a['id'], 'hauling_actual_'));
    expect($alerts)->toHaveCount(2)->and($alerts->firstWhere('id', 'hauling_actual_'.$second->id)['submitted_at'])->toBeNull();
    expect($alerts->first()['source_url'])->toContain($first->id)->toContain('organization_id='.$this->organization->id);
    expect($result['summary']['total_count'])->toBe(array_sum(array_column($result['alerts'], 'count')));
    $dashboard = app(\App\Services\UnifiedDashboardService::class)->getUnifiedData($this->organization);
    expect(collect($dashboard['hauling_attention_tasks'])->pluck('id')->all())->toContain('hauling_actual_'.$first->id, 'hauling_actual_'.$second->id, 'hauling_plan_'.$plan->id);
    $this->get(route('waste-management.haulings.show', ['wasteHauling' => $first->id, 'organization_id' => $this->organization->id]))->assertOk();
    $this->tenants->switchToSchema($this->organization->schema_name);
    config(['hauling-plans.enabled' => false, 'operational-inbox.enabled' => false]);
    $result = $service->summary($this->supervisor, $this->organization, null);
    expect($result['summary']['pending_hauling_approvals_count'])->toBe(2)->and($result['summary']['pending_hauling_plans_count'])->toBe(0);
});

test('actual approval alerts exclude own submissions nonreviewers and decided actuals', function () {
    $actual = haulingActual($this, null, '20.00');
    $service = app(\App\Services\OperationalAlerts::class);
    expect($service->summary($this->creator, $this->organization, null)['summary']['pending_hauling_approvals_count'])->toBe(0);
    $role = Role::factory()->create();
    $operator = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role->id, 'is_super_admin' => false]);
    expect($service->summary($operator, $this->organization, null)['summary']['pending_hauling_approvals_count'])->toBe(0);
    $this->actingAs($this->supervisor);
    $actual->approve($this->supervisor->id);
    expect($service->summary($this->supervisor, $this->organization, null)['summary']['pending_hauling_approvals_count'])->toBe(0);
});

test('actual approval alerts respect reject-only permission and foreign tenant boundaries', function () {
    haulingActual($this, null, '20.00');
    $role = Role::factory()->create();
    $role->permissions()->sync(\App\Models\Permission::where('slug', 'waste_hauling.reject')->pluck('id'));
    $reviewer = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => $role->id, 'is_super_admin' => false]);
    $service = app(\App\Services\OperationalAlerts::class);
    expect($service->summary($reviewer, $this->organization, null)['summary']['pending_hauling_approvals_count'])->toBe(1);
    $other = Organization::factory()->create();
    $this->tenants->createSchema($other->schema_name);
    $this->tenants->switchToSchema($other->schema_name);
    expect($service->summary($this->supervisor, $other, null)['summary']['pending_hauling_approvals_count'])->toBe(0);
    expect(fn () => $service->summary($reviewer, $other, null))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('actual approval alerts remove rejected and cancelled actuals', function (string $status) {
    $actual = haulingActual($this, null, '20.00');
    if ($status === 'rejected') {
        $this->actingAs($this->supervisor);
        $actual->reject($this->supervisor->id, 'Data perlu diperbaiki');
    } else {
        $actual->cancel();
    }
    expect(app(\App\Services\OperationalAlerts::class)->summary($this->supervisor, $this->organization, null)['summary']['pending_hauling_approvals_count'])->toBe(0);
})->with(['rejected', 'cancelled']);

test('multi batch plans reserve explicit per item quantities and replay without duplicate allocations', function () {
    $second = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id, 'quantity' => 25, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    $payload = ['planned_date' => now()->addDays(2)->toDateString(), 'notes' => 'Muatan terperiksa', 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '40.25'],
        ['waste_record_id' => $second->id, 'quantity' => '10.50'],
    ]];
    $url = planRoute($this, 'store');
    $headers = ['Idempotency-Key' => 'multi-plan-create'];
    $this->post($url, $payload, $headers)->assertRedirect()->assertSessionHas('success');
    $this->post($url, $payload, $headers)->assertHeader('Idempotency-Replayed', 'true');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(2)->and(WasteHauling::count())->toBe(0)
        ->and(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe(2)
        ->and($this->record->getRemainingQuantity())->toBe(100.0)->and($second->getRemainingQuantity())->toBe(25.0)
        ->and(app(HaulingPlans::class)->availableFor($this->record))->toBe(59.75)
        ->and(app(HaulingPlans::class)->availableFor($second))->toBe(14.5);
    foreach (WasteHaulingPlan::all() as $plan) {
        expect($plan->status)->toBe('pending_approval')->and($plan->notes)->toBe('Muatan terperiksa');
    }
    $payload['items'][1]['quantity'] = '11.00';
    $this->post($url, $payload, $headers)->assertSessionHas('error');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(2);
});

test('multi batch failure on a later item rolls back earlier plans and audit entries', function (string $state) {
    $second = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id, 'quantity' => 25, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    if ($state === 'draft') {
        $second->update(['status' => 'draft']);
    }
    $payload = ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '20.00'],
        ['waste_record_id' => $second->id, 'quantity' => $state === 'over' ? '25.01' : '1.00'],
    ]];
    $this->post(planRoute($this, 'store'), $payload)->assertSessionHasErrors('items.1.quantity');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0)->and(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe(0)
        ->and($this->record->getReservedHaulingQuantity())->toBe(0.0);
})->with(['over', 'draft']);

test('multi batch validates each amount and duplicate record before any writes', function (string $case) {
    $item = ['waste_record_id' => $this->record->id, 'quantity' => '1.00'];
    $payload = ['planned_date' => now()->toDateString(), 'items' => [$item]];
    $field = 'items.0.quantity';
    if ($case === 'duplicate') {
        $payload['items'][] = [...$item, 'waste_record_id' => strtoupper($this->record->id)];
        $field = 'items.1.waste_record_id';
    } elseif ($case === 'empty') {
        $payload['items'] = [];
        $field = 'items';
    } elseif ($case === 'invalid-id') {
        $payload['items'][0]['waste_record_id'] = 'not-an-id';
        $field = 'items.0.waste_record_id';
    } elseif ($case === 'mixed-contract') {
        $payload['waste_record_id'] = $this->record->id;
        $field = 'waste_record_id';
    } elseif ($case === 'injected-status') {
        $payload['items'][0]['status'] = 'approved';
        $field = 'items.0';
    } elseif ($case === 'non-list') {
        $payload['items'] = ['named' => $item];
        $field = 'items';
    } elseif ($case === 'limit') {
        $payload['items'] = array_fill(0, 51, $item);
        $field = 'items';
    } else {
        $payload['items'][0]['quantity'] = $case;
    }
    $this->post(planRoute($this, 'store'), $payload)->assertSessionHasErrors($field);
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0);
})->with(['0', '-1', '0.001', '10000000000', 'bad', 'duplicate', 'empty', 'invalid-id', 'mixed-contract', 'injected-status', 'non-list', 'limit']);

test('multi batch rejects mixed waste types and does not convert per batch units', function () {
    $otherType = WasteRecord::factory()->approved()->create(['quantity' => 20, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    $payload = ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '1.00'],
        ['waste_record_id' => $otherType->id, 'quantity' => '2.00'],
    ]];
    $this->post(planRoute($this, 'store'), $payload)->assertSessionHasErrors('items');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0);
    $otherType->update(['waste_type_id' => $this->record->waste_type_id, 'unit' => 'ton']);
    $this->post(planRoute($this, 'store'), $payload)->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::where('waste_record_id', $otherType->id)->firstOrFail()->unit)->toBe('ton')
        ->and(WasteHaulingPlan::where('waste_record_id', $this->record->id)->firstOrFail()->unit)->toBe('kg');
});

test('multi batch checks ownership of every item before creating any plan', function () {
    $operator = planOperationalUser($this, 'operator');
    $own = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id, 'quantity' => 20, 'unit' => 'kg', 'created_by' => $operator->id]);
    $this->actingAs($operator)->post(planRoute($this, 'store'), ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $own->id, 'quantity' => '1.00'],
        ['waste_record_id' => $this->record->id, 'quantity' => '1.00'],
    ]])->assertForbidden();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0);
});

test('multi batch identifiers must all belong to the selected tenant', function () {
    $foreign = Organization::factory()->create(['code' => 'EXT-'.fake()->unique()->numerify('######')]);
    $this->tenants->createSchema($foreign->schema_name);
    $this->tenants->runMigrationsForTenant($foreign->schema_name, 'database/migrations/tenant');
    $this->tenants->switchToSchema($foreign->schema_name);
    $record = WasteRecord::factory()->approved()->create(['created_by' => $this->creator->id]);
    $this->post(planRoute($this, 'store'), ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '1.00'],
        ['waste_record_id' => $record->id, 'quantity' => '1.00'],
    ]])->assertSessionHasErrors('items.1.waste_record_id');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0);
});

test('multi batch replay fails closed when an item owner changes', function () {
    $payload = ['planned_date' => now()->toDateString(), 'items' => [['waste_record_id' => $this->record->id, 'quantity' => '1.00']]];
    $headers = ['Idempotency-Key' => 'multi-owner-change'];
    $this->post(planRoute($this, 'store'), $payload, $headers)->assertSessionHas('success');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $this->record->update(['created_by' => $this->supervisor->id]);
    $this->post(planRoute($this, 'store'), $payload, $headers)->assertForbidden();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(1);
});

test('multi batch validation failure leaves no replay receipt and corrected retry can use the same key', function () {
    $second = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id, 'quantity' => 25, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    $payload = ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '20.00'],
        ['waste_record_id' => $second->id, 'quantity' => '25.01'],
    ]];
    $headers = ['Idempotency-Key' => 'multi-corrected-retry'];
    $url = planRoute($this, 'store');
    $this->post($url, $payload, $headers)->assertSessionHasErrors('items.1.quantity');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(0)->and(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe(0)
        ->and(\Illuminate\Support\Facades\DB::table('operational_requests')->count())->toBe(0);
    $payload['items'][1]['quantity'] = '25.00';
    $this->post($url, $payload, $headers)->assertSessionHas('success')->assertHeaderMissing('Idempotency-Replayed');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(2)->and(\Illuminate\Support\Facades\DB::table('operational_requests')->count())->toBe(1);
    $this->post($url, $payload, $headers)->assertHeader('Idempotency-Replayed', 'true');
});

test('parallel multi batch requests cannot overallocate or leave partial plans', function () {
    $second = WasteRecord::factory()->approved()->create(['waste_type_id' => $this->record->waste_type_id, 'quantity' => 25, 'unit' => 'kg', 'created_by' => $this->creator->id]);
    \Illuminate\Support\Facades\DB::unprepared('CREATE FUNCTION multi_plan_delay() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN PERFORM pg_sleep(0.5); RETURN NEW; END $$; CREATE TRIGGER multi_plan_delay BEFORE INSERT ON waste_hauling_plans FOR EACH ROW EXECUTE FUNCTION multi_plan_delay()');
    $request = ['url' => planRoute($this, 'store'), 'web_actor' => $this->creator->id, 'body' => ['planned_date' => now()->toDateString(), 'items' => [
        ['waste_record_id' => $this->record->id, 'quantity' => '60.00'],
        ['waste_record_id' => $second->id, 'quantity' => '15.00'],
    ]]];
    $this->tenants->switchToPublic();
    runPlanWorkers([$request, $request]);
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHaulingPlan::count())->toBe(2)->and($this->record->getReservedHaulingQuantity())->toBe(60.0)
        ->and($second->getReservedHaulingQuantity())->toBe(15.0)->and($this->record->getRemainingQuantity())->toBe(100.0)
        ->and(OperationalAuditLog::where('module', 'waste_hauling_plans')->count())->toBe(2);
});

test('calendar groups batches and records each schedule decision without moving stock', function () {
    $original = now()->addDays(3)->toDateString();
    $next = now()->addDays(5)->toDateString();
    $this->post(planRoute($this, 'store'), ['planned_date' => $original, 'items' => [['waste_record_id' => $this->record->id, 'quantity' => 20]]])->assertSessionHasNoErrors();
    $this->tenants->switchToSchema($this->organization->schema_name);
    $plan = WasteHaulingPlan::sole();
    expect($plan->group_number)->toStartWith('RP-');
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $url = planRoute($this, 'schedule', $plan);
    $this->actingAs($this->creator)->post($url, ['decision' => 'request', 'requested_date' => $next, 'reason' => 'Jadwal vendor'])->assertSessionHasNoErrors();
    $this->tenants->switchToSchema($this->organization->schema_name);
    $plan->refresh();
    expect($plan->planned_date->toDateString())->toBe($original)->and($plan->schedule_decision)->toBe('pending');
    $data = ['decision' => 'approve', 'schedule_request_id' => $plan->schedule_request_id];
    $this->post($url, $data)->assertForbidden();
    $this->actingAs($this->supervisor)->post($url, $data)->assertSessionHasNoErrors();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($plan->refresh()->planned_date->toDateString())->toBe($next)->and($this->record->refresh()->getRemainingQuantity())->toEqual(100);
    $this->get(planRoute($this, 'show', $plan))->assertInertia(fn (AssertableInertia $page) => $page->has('activity', 4));
    $this->get(route('waste-management.audit.index', ['organization_id' => $this->organization->id, 'actor' => $this->supervisor->name, 'number' => $plan->group_number]))->assertInertia(fn (AssertableInertia $page) => $page->has('entries', 2)->where('entries.0.actor_name', $this->supervisor->name));
});

test('rejected schedule preserves its day and a stale review cannot approve a later request', function () {
    $plan = haulingPlan($this);
    $original = $plan->planned_date->toDateString();
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $url = planRoute($this, 'schedule', $plan);
    $request = ['decision' => 'request', 'requested_date' => now()->addDays(8)->toDateString(), 'reason' => 'Vendor'];
    $this->actingAs($this->creator)->post($url, $request)->assertSessionHasNoErrors();
    $this->tenants->switchToSchema($this->organization->schema_name);
    $id = $plan->refresh()->schedule_request_id;
    expect(fn () => haulingActual($this, $plan))->toThrow(OperationalConflict::class);
    $this->actingAs($this->supervisor)->post($url, ['decision' => 'reject', 'reason' => 'Jadwal penuh', 'schedule_request_id' => $id])->assertSessionHasNoErrors();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($plan->refresh()->planned_date->toDateString())->toBe($original)->and($plan->schedule_decision)->toBe('rejected');
    $this->actingAs($this->creator)->post($url, $request)->assertSessionHasNoErrors();
    $this->actingAs($this->supervisor)->post($url, ['decision' => 'approve', 'schedule_request_id' => $id])->assertSessionHasErrors('decision');
    $this->get(route('waste-management.audit.index', ['organization_id' => $this->organization->id, 'export' => 1]))->assertDownload('aktivitas-b3.xlsx');
});

test('geotags validate location policy and preserve evidence on the batch journey', function () {
    $args = ['organization_id' => $this->organization->id];
    $url = route('waste-management.geo.store', ['record', $this->record->id, ...$args]);
    $point = ['method' => 'gps', 'latitude' => -6.1, 'longitude' => 106.1, 'accuracy' => 10, 'captured_at' => now()->toIso8601String()];
    $settings = app(\App\Services\GeoService::class)->settings();
    $settings['areas'][] = ['name' => 'TPS Utama', 'event' => 'record', 'latitude' => -6.1, 'longitude' => 106.1, 'radius' => 200];
    $this->put(route('waste-management.geo.save', $args), $settings)->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, ['geotag' => [...$point, 'latitude' => 91]])->assertSessionHasErrors('geotag.latitude');
    $this->post($url, ['geotag' => [...$point, 'latitude' => -6.4]])->assertSessionHasErrors('geotag.reason');
    $this->post($url, ['geotag' => $point])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, ['geotag' => $point])->assertSessionHasErrors('geotag.reason');
    $this->post($url, ['geotag' => [...$point, 'latitude' => -6.4, 'reason' => 'Lokasi diperbarui']])->assertSessionHasNoErrors();
    $this->get(route('waste-management.records.show', [$this->record->id, ...$args]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('locations.tags', 2)->where('locations.tags.0.quality', 'outside')->where('locations.tags.1.quality', 'good')->where('locations.tags.1.captured_at', \Carbon\CarbonImmutable::parse($point['captured_at'])->utc()->toISOString()));
});

test('geotags enforce required locations on API actuals atomically and report the approved quantity only', function () {
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $settings = app(\App\Services\GeoService::class)->settings();
    $settings['modes']['hauling'] = 'required';
    $settings['exceptions'] = false;
    \App\Models\GeoSetting::create(['actor_id' => $this->creator->id, 'settings' => $settings]);
    $token = \Illuminate\Support\Str::random(40);
    \App\Models\ApiToken::create(['user_id' => $this->creator->id, 'name' => 'API location', 'token' => hash('sha256', $token)]);
    $this->withToken($token);
    $params = ['organization_id' => $this->organization->id];
    $url = route('api.v1.waste-haulings.store', $params);
    $payload = ['waste_record_id' => $this->record->id, 'waste_hauling_plan_id' => $plan->id, 'hauling_date' => today()->toDateString(), 'quantity' => '25.00'];
    $this->postJson($url, $payload)->assertUnprocessable();
    $this->postJson($url, [...$payload, 'geotag' => ['method' => 'exception', 'reason' => 'GPS gagal']])->assertUnprocessable();
    $this->postJson($url, [...$payload, 'geotag' => ['method' => 'gps', 'latitude' => -6, 'longitude' => 106, 'accuracy' => 9, 'captured_at' => now()->toIso8601String()]])->assertCreated();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect(WasteHauling::count())->toBe(1)->and(\App\Models\OperationalGeotag::count())->toBe(1);
    $this->get(route('waste-management.records.show', [$this->record->id, ...$params]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('wasteRecord.approved_hauled_quantity', 0)->where('wasteRecord.pending_actual_quantity', 25)->where('wasteRecord.plan_reserved_quantity', 55)->where('wasteRecord.available_quantity', 20)->where('locations.tags.0.event', 'hauling')->has('activity.0.actor_name')->where('activity', fn ($events): bool => collect($events)->contains('reference_id', $plan->id)));
});

test('geotags protect private photos and reject access to another owners evidence', function () {
    \Illuminate\Support\Facades\Storage::fake('local');
    $params = ['organization_id' => $this->organization->id];
    $url = route('waste-management.geo.store', ['receipt', $this->record->id, ...$params]);
    $this->post($url, ['geotag' => ['method' => 'gps', 'latitude' => 0, 'longitude' => 0, 'accuracy' => 1, 'captured_at' => now()->toIso8601String(), 'photo' => \Illuminate\Http\UploadedFile::fake()->image('photo.jpg', 64, 64)]])->assertSessionHasNoErrors();
    $this->tenants->switchToSchema($this->organization->schema_name);
    $tag = \App\Models\OperationalGeotag::firstOrFail();
    $photo = route('waste-management.geo.photo', [$tag->id, ...$params]);
    $this->get($photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $user = User::factory()->create(['organization_id' => $this->organization->id, 'role_id' => null, 'is_super_admin' => false, 'email_verified_at' => now()]);
    $this->actingAs($user)->get($photo)->assertForbidden();
    $this->put(route('waste-management.geo.save', $params), [])->assertForbidden();
});

test('mobile plan lifecycle uses token tenant permissions and separated decisions', function () {
    $tokens = [];
    foreach ([$this->creator, $this->supervisor] as $user) {
        $token = (string) \Illuminate\Support\Str::uuid();
        \App\Models\ApiToken::create(['user_id' => $user->id, 'name' => 'Mobile fixture', 'token' => hash('sha256', $token)]);
        $tokens[] = $token;
    }
    $url = '/api/v1/hauling-plans';
    $payload = ['waste_record_id' => $this->record->id, 'quantity' => '20', 'planned_date' => now()->addDays(3)->toDateString()];
    $this->tenants->switchToPublic();
    $id = $this->withToken($tokens[0])->postJson($url, $payload)->assertCreated()->json('data.0.id');
    $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/dashboard?with_alerts=1')->assertOk()->assertJsonPath('data.plans_enabled', true)->assertJsonStructure(['data' => ['alerts', 'attention', 'trends' => [['name', 'unit', 'rows']]]]);
    $this->getJson('/api/v1/waste-records/'.$this->record->id)->assertOk()->assertJsonStructure(['data' => ['activity', 'locations', 'available_quantity']]);
    $detail = "$url/$id";
    $this->getJson($detail)->assertOk()->assertJsonPath('data.abilities.can_approve', false);
    $this->withToken($tokens[1])->postJson("$detail/approve")->assertOk();
    $this->withToken($tokens[0])->postJson("$detail/schedule", ['decision' => 'request', 'requested_date' => now()->addDays(4)->toDateString(), 'reason' => 'Ubah jadwal'])->assertOk();
    $requestId = $this->withToken($tokens[1])->getJson($detail)->assertOk()->assertJsonPath('data.abilities.can_approve_schedule', true)->json('data.schedule_request_id');
    $this->postJson("$detail/schedule", ['decision' => 'approve', 'schedule_request_id' => $requestId])->assertOk();
    $this->postJson("$detail/close", ['closure_reason' => 'Selesai'])->assertOk();
});

test('mobile plan limits operators to authorized approved pairs and rejects foreign tenants', function () {
    $coordinator = planOperationalUser($this, 'coordinator');
    $operator = planOperationalUser($this, 'operator');
    $supervisor = planOperationalUser($this, 'supervisor');
    $this->creator = $coordinator;
    $this->actingAs($coordinator);
    $plan = haulingPlan($this);
    $token = (string) \Illuminate\Support\Str::uuid();
    \App\Models\ApiToken::create(['user_id' => $operator->id, 'name' => 'Fixture', 'token' => hash('sha256', $token)]);
    $url = '/api/v1/hauling-plans/'.$plan->id;
    $body = ['waste_record_id' => $this->record->id, 'hauling_date' => app(HaulingPlans::class)->actualDateLimit(), 'quantity' => 30];
    $this->tenants->switchToPublic();
    $this->withToken($token)->getJson($url)->assertForbidden();
    $this->tenants->switchToSchema($this->organization->schema_name);
    $this->actingAs($supervisor);
    $plan->approve($supervisor->id);
    $this->tenants->switchToPublic();
    $this->getJson($url)->assertOk()->assertJsonPath('data.abilities.can_realize', true);
    $this->getJson('/api/v1/waste-records?attention=expired')->assertOk();
    $this->postJson($url.'/approve')->assertForbidden();
    $this->postJson('/api/v1/waste-haulings', $body)->assertForbidden();
    $this->postJson('/api/v1/waste-haulings', $body + ['waste_hauling_plan_id' => $plan->id])->assertCreated();
    $other = Organization::factory()->create();
    $this->tenants->createSchema($other->schema_name);
    $this->tenants->runMigrationsForTenant($other->schema_name, 'database/migrations/tenant');
    $this->tenants->switchToPublic();
    $operator->update(['organization_id' => $other->id]);
    $this->getJson($url)->assertNotFound();
});

test('mobile location enforces FABA creation and records receipt corrections', function () {
    $settings = app(\App\Services\GeoService::class)->settings();
    $settings['modes']['production'] = 'required';
    \App\Models\GeoSetting::create(['actor_id' => $this->creator->id, 'settings' => $settings]);
    $token = \Illuminate\Support\Str::random(40);
    \App\Models\ApiToken::create(['user_id' => $this->creator->id, 'name' => 'Fixture', 'token' => hash('sha256', $token)]);
    $point = ['method' => 'gps', 'accuracy' => 5, 'latitude' => -6, 'longitude' => 106, 'captured_at' => now()->toIso8601String()];
    $this->tenants->switchToPublic();
    $this->withToken($token)->getJson('/api/v1/geo/config')->assertJsonPath('data.modes.production', 'required');
    $payload = ['transaction_date' => now()->toDateString(), 'material_type' => 'fly_ash', 'movement_type' => 'production', 'quantity' => 5];
    $this->postJson('/api/v1/faba/production', $payload)->assertUnprocessable();
    $id = $this->postJson('/api/v1/faba/production', $payload + ['geotag' => $point])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/faba/production/'.$id)->assertJsonPath('data.locations.tags.0.event', 'production');
    $url = '/api/v1/geo/receipt/'.$this->record->id;
    $this->postJson($url, ['geotag' => $point])->assertCreated();
    $this->postJson($url, ['geotag' => $point])->assertUnprocessable();
    $this->postJson($url, ['geotag' => $point + ['reason' => 'Koreksi penerimaan']])->assertCreated();
});

test('journey110 separates physical balance from unallocated stock and executable plan balance', function () {
    $plan = haulingPlan($this, '80.00');
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    $actual = haulingActual($this, $plan, '40.00');
    $this->actingAs($this->supervisor);
    $actual->approve($this->supervisor->id);
    $this->actingAs($this->creator);
    haulingActual($this, $plan, '15.00');

    $this->get(planRoute($this, 'index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('records.0.available_quantity', 20)
        ->where('records.0.remaining_quantity', 60));
    $this->get(route('waste-management.records.show', [$this->record->id, 'organization_id' => $this->organization->id]))
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('activePlans.0.remaining', 25)
        ->where('wasteRecord.can_plan', true)
        ->where('wasteRecord.pending_actual_quantity', 15)
        ->where('wasteRecord.available_quantity', 20));
});

test('journey110 keeps a correction as draft or submits it for independent approval', function (string $action, string $status) {
    $record = WasteRecord::factory()->create([
        'created_by' => $this->creator->id,
        'waste_type_id' => $this->record->waste_type_id,
        'status' => 'rejected',
        'rejection_reason' => 'Periksa berat.',
        'unit' => 'kg',
        'quantity' => 50,
    ]);
    $params = ['organization_id' => $this->organization->id];
    $this->put(route('waste-management.records.update', [$record->id, ...$params]), [
        'date' => today()->toDateString(),
        'waste_type_id' => $record->waste_type_id,
        'quantity' => 65,
        'unit' => 'kg',
        'revision_action' => $action,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($record->refresh()->status)->toBe($status)->and((float) $record->quantity)->toBe(65.0);
    if ($action === 'resubmit') {
        expect($record->rejection_reason)->toBeNull();
        $url = route('waste-management.records.pending-approval', $params);
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('wasteRecords.0.can_approve', false));
        $this->actingAs($this->supervisor)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('wasteRecords.0.can_approve', true));
    }
})->with([['draft', 'draft'], ['resubmit', 'pending_review']]);

test('journey110 requires the recording location before saving a resubmission', function () {
    $settings = app(\App\Services\GeoService::class)->settings();
    $settings['modes']['record'] = 'required';
    \App\Models\GeoSetting::create(['actor_id' => $this->creator->id, 'settings' => $settings]);
    $record = WasteRecord::factory()->create([
        'created_by' => $this->creator->id,
        'waste_type_id' => $this->record->waste_type_id,
        'status' => 'rejected',
        'rejection_reason' => 'Periksa berat.',
        'unit' => 'kg',
        'quantity' => 50,
    ]);
    $params = [$record->id, 'organization_id' => $this->organization->id];
    $this->get(route('waste-management.records.edit', $params))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('needsLocation', true));
    $this->put(route('waste-management.records.update', $params), [
        'date' => today()->toDateString(),
        'waste_type_id' => $record->waste_type_id,
        'quantity' => 65,
        'unit' => 'kg',
        'revision_action' => 'resubmit',
    ])->assertSessionHasErrors('geotag');
    $this->tenants->switchToSchema($this->organization->schema_name);
    expect($record->refresh()->status)->toBe('rejected')->and((float) $record->quantity)->toBe(50.0);
});

test('field150 saves an offline draft once and rejects mismatched scope or edited replay', function () {
    $params = ['organization_id' => $this->organization->id];
    $payload = ['field_key' => (string) \Illuminate\Support\Str::uuid(), 'field_scope' => $this->creator->id.'/'.$this->organization->id, 'date' => today()->toDateString(), 'quantity' => 3, 'unit' => 'kg', 'waste_type_id' => $this->record->waste_type_id];
    $url = route('waste-management.records.store', $params);
    $this->post($url, [...$payload, 'field_scope' => 'wrong'])->assertSessionHasErrors('field_key');
    $this->post($url, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $this->post($url, [...$payload, 'quantity' => 7])->assertSessionHasErrors('field_key');
    $this->tenants->switchToSchema($this->organization->schema_name);
    $draft = WasteRecord::where('status', 'draft')->sole();
    expect((float) $draft->quantity)->toBe(3.0);
    $this->get(route('waste-management.records.show', [$draft->id, ...$params]))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('passportQr', fn ($value) => str_starts_with($value, 'data:image/svg+xml;base64,') && str_contains(base64_decode(explode(',', $value)[1]), '<svg')));
});
test('field150 only shows due and unfulfilled work and approved stock', function () {
    $plan = haulingPlan($this);
    $this->actingAs($this->supervisor);
    $plan->approve($this->supervisor->id);
    $analysis = app(\App\Services\DashboardAnalysis::class);
    expect($analysis->dailyPlans($this->supervisor))->toBeEmpty();
    $this->travel(4)->days();
    expect($analysis->dailyPlans($this->supervisor)[0]['late'])->toBeTrue();
    $data = $analysis->b3($this->supervisor, today()->subYears(2)->toDateString(), today()->toDateString());
    expect($data['logistics']['stock']->first()['rate'])->toBeNull();
});

test('parallel operator claims leave exactly one owner and a stale version conflict', function () {
    $set = \Tests\Support\SyntheticOrganizations::build();
    $this->tenants->switchToSchema($set->unitA->schema_name);
    $this->actingAs($set->coordinatorA);
    $record = WasteRecord::factory()->approved()->create(['quantity' => 100, 'unit' => 'kg', 'created_by' => $set->coordinatorA->id, 'date' => today()->subDays(3)]);
    $plan = WasteHaulingPlan::create(['waste_record_id' => $record->id, 'planned_date' => today()->subDay(), 'quantity' => 80, 'unit' => 'kg', 'status' => 'pending_approval', 'created_by' => $set->coordinatorA->id, 'submitted_by' => $set->coordinatorA->id, 'submitted_at' => now()]);
    $this->actingAs($set->supervisorA);
    $plan->approve($set->supervisorA->id);
    \Illuminate\Support\Facades\DB::unprepared('CREATE FUNCTION claim_delay() RETURNS trigger LANGUAGE plpgsql AS $$ BEGIN PERFORM pg_sleep(1); RETURN NEW; END $$; CREATE TRIGGER claim_delay BEFORE INSERT ON hauling_plan_claims FOR EACH ROW EXECUTE FUNCTION claim_delay()');
    $this->tenants->switchToPublic();
    $base = ['url' => route('api.v1.handover', $plan->id), 'body' => ['action' => 'claim', 'version' => 0]];
    $results = runPlanWorkers([$base + ['token' => $set->apiTokenFor($set->operatorA1)], $base + ['token' => $set->apiTokenFor($set->operatorA2)]], true);
    $this->tenants->switchToSchema($set->unitA->schema_name);
    expect(collect($results)->pluck('status')->sort()->values()->all())->toBe([200, 422])
        ->and(\Illuminate\Support\Facades\DB::table('hauling_plan_claims')->where('plan_id', $plan->id)->count())->toBe(1)
        ->and(app(\App\Services\PlanHandover::class)->current($plan->id)->owner_id)->toBeIn([$set->operatorA1->id, $set->operatorA2->id]);
});
