<?php

use App\Models\Role;
use App\Models\User;
use App\Services\TenantService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, RefreshDatabase::class);

test('directory workload stays bounded across synthetic organizations and users', function () {
    $this->withoutVite();
    bootstrapFeatureTestCase();
    $admin = User::factory()->create(['organization_id' => null, 'is_super_admin' => true]);
    $tenants = app(TenantService::class);
    $measure = function (User $actor, string $route, int $size): int {
        $this->actingAs($actor);
        $ms = [];
        $url = route($route);
        DB::enableQueryLog();
        for ($i = 0; $i <= 10; $i++) {
            DB::flushQueryLog();
            $start = hrtime(true);
            $response = $this->get($url)->assertOk();
            if ($i) {
                $ms[] = round((hrtime(true) - $start) / 1e6, 2);
            }
        }
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        sort($ms);
        $bytes = strlen($response->getContent());
        $median = ($ms[4] + $ms[5]) / 2;
        fwrite(STDERR, "$route $size Q=$queries bytes=$bytes ms=$median p95=$ms[9]\n");

        return $queries;
    };
    $n = 0;
    foreach ([1, 10, 50] as $size) {
        while ($n < $size) {
            $n++;
            if ($n > 1) {
                $copy = \App\Models\Organization::factory()->create(['name' => "Synthetic $n", 'code' => "TEST$n", 'schema_name' => "bench_$n", 'is_active' => true]);
                $tenants->createSchema($copy->schema_name);
                foreach ([...\App\Services\TenantReadinessService::REQUIRED_TABLES, 'faba_movements', 'vendor_agreements', 'master_package_entries', 'waste_haulings', 'faba_monthly_approvals'] as $table) {
                    DB::statement('CREATE TABLE "bench_'.$n.'"."'.$table.'" (LIKE "'.$unit->schema_name.'"."'.$table.'")');
                }

                continue;
            }
            $unit = $tenants->provisionOrganization(['name' => "Synthetic $n", 'code' => "TEST$n", 'is_active' => true]);
        }
        $orgQueries[$size] = $measure($admin, 'admin.organizations.index', $size);
    }
    $roles = Role::pluck('id', 'slug');
    $actor = User::factory()->create(['organization_id' => $unit->id, 'role_id' => $roles['supervisor'], 'is_super_admin' => false]);
    $n = 1;
    foreach ([10, 100, 1000] as $size) {
        User::factory()->count($size - $n)->create(['organization_id' => $unit->id, 'role_id' => $roles['operator'], 'is_super_admin' => false]);
        $n = $size;
        $teamQueries[$size] = $measure($actor, 'waste-management.team.index', $size);
    }
    expect($teamQueries[1000])->toBeLessThanOrEqual($teamQueries[100] + 1)
        ->and($orgQueries[50])->toBeLessThanOrEqual($orgQueries[10] + 1);
})->group('benchmark');
