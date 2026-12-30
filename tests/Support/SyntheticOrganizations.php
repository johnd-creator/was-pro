<?php

namespace Tests\Support;

use App\Models\FabaMovement;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Models\WasteRecord;
use App\Models\WasteType;
use App\Services\TenantService;
use Illuminate\Support\Collection;

/**
 * Synthetic AK-01 fixture: two fully provisioned organizations with the standard
 * role matrix, plus a super admin, an inactive-organization account, an
 * inactive-role account and an account without an organization.
 */
final class SyntheticOrganizations
{
    /**
     * Build the fixture and return every account and organization for reuse.
     */
    public static function build(?TenantService $tenants = null): OrganizationSet
    {
        $tenants ??= app(TenantService::class);
        $set = new OrganizationSet;

        $set->unitA = $tenants->provisionOrganization(['name' => 'Unit Alpha A', 'code' => 'UNITA', 'is_active' => true]);
        $set->unitB = $tenants->provisionOrganization(['name' => 'Unit Beta B', 'code' => 'UNITB', 'is_active' => true]);

        $roles = Role::query()->whereIn('slug', ['operator', 'coordinator', 'supervisor', 'admin'])->pluck('id', 'slug');

        foreach (['A' => $set->unitA, 'B' => $set->unitB] as $suffix => $organization) {
            foreach (['operator', 'operator', 'coordinator', 'supervisor', 'admin'] as $index => $slug) {
                $label = $slug.($slug === 'operator' ? ' '.($index + 1) : '');
                $set->accounts[$suffix][$label] = User::factory()->create([
                    'name' => 'Tim '.$suffix.' '.$label,
                    'organization_id' => $organization->id,
                    'role_id' => $roles[$slug],
                    'is_super_admin' => false,
                ]);
            }
        }

        $set->superAdmin = User::factory()->create(['organization_id' => null, 'is_super_admin' => true]);
        $set->unassignedUser = User::factory()->create(['organization_id' => null, 'role_id' => $roles['operator'], 'is_super_admin' => false]);

        $set->inactiveUnit = $tenants->provisionOrganization(['name' => 'Unit Nonaktif', 'code' => 'UNITX', 'is_active' => true]);
        $set->inactiveUnit->update(['is_active' => false]);
        $set->inactiveUnitUser = User::factory()->create([
            'organization_id' => $set->inactiveUnit->id,
            'role_id' => $roles['operator'],
            'is_super_admin' => false,
        ]);

        $operatorRole = Role::query()->where('slug', 'operator')->firstOrFail();
        $dormantRole = Role::query()->create([
            'name' => 'Peran Nonaktif Uji',
            'slug' => 'inactive_probe',
            'description' => 'Peran uji AK-01 untuk akun nonaktif.',
            'level' => 10,
            'is_active' => false,
        ]);
        $dormantRole->permissions()->sync($operatorRole->permissions()->pluck('permissions.id'));
        $set->inactiveRoleUser = User::factory()->create([
            'organization_id' => $set->unitA->id,
            'role_id' => $dormantRole->id,
            'is_super_admin' => false,
        ]);

        foreach (['A' => $set->unitA, 'B' => $set->unitB] as $suffix => $organization) {
            $tenants->switchToSchema($organization->schema_name);
            $type = WasteType::factory()->create();
            $set->wasteTypes[$suffix] = $type;
            $set->wasteRecords[$suffix] = WasteRecord::factory()->draft()->create([
                'waste_type_id' => $type->id,
                'record_number' => 'WR-SYN-'.$suffix,
                'created_by' => $set->accounts[$suffix]['operator 1']->id,
            ]);
            $set->fabaMovements[$suffix] = FabaMovement::factory()->create([
                'note' => 'FABA-SYN-'.$suffix,
                'movement_type' => FabaMovement::TYPE_PRODUCTION,
                'stock_effect' => FabaMovement::STOCK_EFFECT_IN,
                'vendor_id' => null,
                'internal_destination_id' => null,
                'purpose_id' => null,
                'material_type' => FabaMovement::MATERIAL_BOTTOM_ASH,
                'transaction_date' => '2026-03-12',
                'period_year' => 2026,
                'period_month' => 3,
                'quantity' => $suffix === 'A' ? 11 : 22,
                'created_by' => $set->accounts[$suffix]['operator 1']->id,
            ]);
        }

        $tenants->switchToPublic();

        return $set;
    }
}

/**
 * @property-read User $operatorA1
 * @property-read User $operatorA2
 * @property-read User $coordinatorA
 * @property-read User $supervisorA
 * @property-read User $adminA
 * @property-read User $operatorB1
 * @property-read User $operatorB2
 * @property-read User $coordinatorB
 * @property-read User $supervisorB
 * @property-read User $adminB
 */
final class OrganizationSet
{
    public Organization $unitA;

    public Organization $unitB;

    public Organization $inactiveUnit;

    /** @var array<string, array<string, User>> */
    public array $accounts = [];

    /** @var array<string, WasteType> */
    public array $wasteTypes = [];

    /** @var array<string, WasteRecord> */
    public array $wasteRecords = [];

    /** @var array<string, FabaMovement> */
    public array $fabaMovements = [];

    public User $superAdmin;

    public User $unassignedUser;

    public User $inactiveUnitUser;

    public User $inactiveRoleUser;

    /** @return Collection<int, User> */
    public function everyone(): Collection
    {
        return collect($this->accounts)->flatten();
    }

    /** Issue a mobile API token for a fixture account. */
    public function apiTokenFor(User $user, string $name = 'synthetic-device'): string
    {
        $plain = 'synthetic-token-'.$user->id;

        \App\Models\ApiToken::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'token' => hash('sha256', $plain),
            'expires_at' => now()->addDay(),
        ]);

        return $plain;
    }

    public function __get(string $key): ?User
    {
        if (! preg_match('/^(operator|coordinator|supervisor|admin)([AB])(\d?)$/', $key, $matches)) {
            throw new \RuntimeException("Unknown fixture account [{$key}].");
        }

        $label = $matches[1].($matches[3] !== '' ? ' '.$matches[3] : '');

        return $this->accounts[$matches[2]][$label] ?? null;
    }
}
