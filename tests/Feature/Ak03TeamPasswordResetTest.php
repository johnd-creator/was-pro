<?php

use App\Models\AdministrationEvent;
use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\Support\SyntheticOrganizations;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    bootstrapFeatureTestCase();
    $this->fixture = SyntheticOrganizations::build();
});

function resetTarget(User $actor, User $target): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($actor)
        ->post(route('waste-management.team.send-password-reset', $target), [
            'user_id' => $target->id,
        ]);
}

test('team managers use the scoped directory without user or role administration', function () {
    foreach ([$this->fixture->coordinatorA, $this->fixture->supervisorA] as $manager) {
        $this->actingAs($manager)->get(route('admin.users.index'))->assertForbidden();
        $this->get(route('admin.roles.index'))->assertForbidden();
        $this->get(route('waste-management.team.index'))->assertOk();
    }
});

test('team directory lists only the local organization with masked data', function () {
    $this->actingAs($this->fixture->coordinatorA)->get(route('waste-management.team.index'))->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('organizationName', $this->fixture->unitA->name)
            ->has('members', 6)
            ->missing('members.*.email')
            ->where('canSendReset', true));

    $this->actingAs($this->fixture->operatorA1)->get(route('waste-management.team.index'))->assertForbidden();
    $this->actingAs($this->fixture->unassignedUser)->get(route('waste-management.team.index'))->assertForbidden();
});

test('coordinator can help their operator but not edit or delete accounts', function () {
    resetTarget($this->fixture->coordinatorA, $this->fixture->operatorA1)
        ->assertRedirect()
        ->assertSessionHas('success', 'Permintaan reset diterima. Minta pengguna memeriksa email.');

    $this->actingAs($this->fixture->coordinatorA)
        ->put(route('admin.users.update', $this->fixture->operatorA1), [])->assertForbidden();
    $this->delete(route('admin.users.destroy', $this->fixture->operatorA1))->assertForbidden();
});

test('reset requires identical route and confirmation targets', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $this->actingAs($this->fixture->coordinatorA)
        ->post(route('waste-management.team.send-password-reset', $this->fixture->operatorA1), [
            'user_id' => $this->fixture->operatorA2->id,
        ])->assertSessionHasErrors('user_id');
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});

test('reset matrix rejects self peers super admins inactive roles and other organizations', function () {
    // Foreign organization target: validation fails without revealing the owner.
    resetTarget($this->fixture->coordinatorA, $this->fixture->operatorB1)
        ->assertSessionHasErrors('user_id');

    // Self, peer coordinator, supervisor, super admin, admin: refused per matrix.
    foreach ([
        ['coordinatorA', 'coordinatorA'],
        ['coordinatorA', 'supervisorA'],
        ['coordinatorA', 'adminA'],
        ['supervisorA', 'supervisorA'],
    ] as [$actorKey, $targetKey]) {
        $response = resetTarget($this->fixture->{$actorKey}, $this->fixture->{$targetKey});
        $response->assertRedirect();
        expect(session('error'))->not->toBeNull();
        $this->flushSession();
    }

    // Inactive role target.
    $response = resetTarget($this->fixture->supervisorA, $this->fixture->inactiveRoleUser);
    $response->assertRedirect();
    expect(session('error'))->not->toBeNull();

    // Account on another (inactive) organization: rejected during scoped
    // validation without revealing the owner.
    resetTarget($this->fixture->supervisorA, $this->fixture->inactiveUnitUser)
        ->assertSessionHasErrors('user_id');

    // Super Admin flag: refused even inside the same organization.
    $superAdminInA = User::factory()->create(['organization_id' => $this->fixture->unitA->id, 'is_super_admin' => true]);
    $response = resetTarget($this->fixture->supervisorA, $superAdminInA);
    $response->assertRedirect();
    expect(session('error'))->not->toBeNull();

    expect(AdministrationEvent::query()->where('action', 'Tautan reset dikirim')->count())->toBe(0);
});

test('supervisor can help coordinators and operators in their organization', function () {
    resetTarget($this->fixture->supervisorA, $this->fixture->coordinatorA)
        ->assertSessionHas('success', 'Permintaan reset diterima. Minta pengguna memeriksa email.');
    $this->flushSession();
    resetTarget($this->fixture->supervisorA, $this->fixture->operatorA2)
        ->assertSessionHas('success', 'Permintaan reset diterima. Minta pengguna memeriksa email.');
});

test('supervisor cannot help another organization even with a valid id', function () {
    resetTarget($this->fixture->supervisorA, $this->fixture->operatorB1)
        ->assertSessionHasErrors('user_id');
});

test('request sends exactly one notification to the account address', function () {
    \Illuminate\Support\Facades\Notification::fake();

    resetTarget($this->fixture->supervisorA, $this->fixture->operatorA1)->assertRedirect();

    \Illuminate\Support\Facades\Notification::assertSentTimes(
        \Illuminate\Auth\Notifications\ResetPassword::class,
        1,
    );
    \Illuminate\Support\Facades\Notification::assertSentTo(
        $this->fixture->operatorA1,
        \Illuminate\Auth\Notifications\ResetPassword::class,
    );
});

test('forged destination address in the payload is ignored', function () {
    \Illuminate\Support\Facades\Notification::fake();

    $this->actingAs($this->fixture->supervisorA)
        ->post(route('waste-management.team.send-password-reset', $this->fixture->operatorA1), [
            'user_id' => $this->fixture->operatorA1->id,
            'email' => 'attacker@example.com',
        ])->assertRedirect()->assertSessionHas('success');

    \Illuminate\Support\Facades\Notification::assertSentTo(
        $this->fixture->operatorA1,
        \Illuminate\Auth\Notifications\ResetPassword::class,
    );
    \Illuminate\Support\Facades\Notification::assertNotSentTo($this->fixture->supervisorA, \Illuminate\Auth\Notifications\ResetPassword::class);
});

test('audit trail records requests without storing tokens or passwords', function () {
    \Illuminate\Support\Facades\Notification::fake();

    resetTarget($this->fixture->supervisorA, $this->fixture->operatorA1)->assertRedirect();

    $event = AdministrationEvent::query()->where('action', 'Tautan reset dikirim')->firstOrFail();
    expect($event->target_id)->toBe($this->fixture->operatorA1->id)
        ->and($event->actor_id)->toBe($this->fixture->supervisorA->id)
        ->and($event->changes['fitur'] ?? null)->toBe('reset tim')
        ->and(array_key_exists('token', $event->changes))->toBeFalse()
        ->and(array_key_exists('password', $event->changes))->toBeFalse()
        ->and(json_encode($event->getAttributes()))->not->toContain('reset-password/bulk');
});

test('completed reset revokes api tokens and web sessions', function () {
    $target = $this->fixture->operatorA1;
    $plainToken = 'pre-reset-device-token';
    ApiToken::query()->create([
        'user_id' => $target->id,
        'name' => 'old-device',
        'token' => hash('sha256', $plainToken),
        'expires_at' => now()->addDay(),
    ]);

    // Simulate a concurrent web session for the target, then the owner
    // follows the link from a logged-out device (Fortify guest route).
    $this->actingAs($target)->get(route('dashboard'))->assertOk();
    $this->post('/logout');

    $connection = $target->getConnection();
    $connection->statement('CREATE TEMPORARY TABLE reset_test_sessions (id varchar primary key, user_id uuid, payload text, last_activity integer, ip_address varchar, user_agent text)');
    config(['session.driver' => 'database', 'session.table' => 'reset_test_sessions']);
    $connection->table('reset_test_sessions')->insert([
        ['id' => 'previous', 'user_id' => $target->id],
        ['id' => 'unrelated', 'user_id' => $this->fixture->operatorA2->id],
    ]);

    $broker = Password::broker('users');
    $token = $broker->createToken($target);

    $response = $this->post('/reset-password', [
        'token' => $token,
        'email' => $target->email,
        'password' => 'New-Strong-Passw0rd!',
        'password_confirmation' => 'New-Strong-Passw0rd!',
    ]);
    $response->assertRedirect(route('login'));

    expect(Hash::check('New-Strong-Passw0rd!', $target->fresh()->password))->toBeTrue();
    expect(ApiToken::query()->where('user_id', $target->id)->exists())->toBeFalse();

    expect($connection->table('reset_test_sessions')->where('id', 'previous')->exists())->toBeFalse()
        ->and($connection->table('reset_test_sessions')->where('id', 'unrelated')->exists())->toBeTrue()
        ->and(\App\Models\AdministrationEvent::where('actor_id', $target->id)->where('action', 'Pemulihan kata sandi selesai')->exists())->toBeTrue();

    // Reusing the same token must fail.
    $this->post('/reset-password', [
        'token' => $token,
        'email' => $target->email,
        'password' => 'Another-Passw0rd!',
        'password_confirmation' => 'Another-Passw0rd!',
    ])->assertSessionHasErrors('email');
});

test('rate limiting slows repeated requests per actor and target', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $actor = $this->fixture->supervisorA;
    $target = $this->fixture->operatorA1;

    resetTarget($actor, $target)->assertRedirect()->assertSessionHas('success');
    $this->flushSession();

    // The framework broker throttles repeat requests for the same target,
    // and the service surfaces it as an actionable message.
    resetTarget($actor, $target)->assertRedirect();
    expect(session('error'))->toContain('baru saja dikirim');

    // Switching to another target still works within the same window.
    $this->flushSession();
    resetTarget($actor, $this->fixture->operatorA2)->assertRedirect()->assertSessionHas('success');
});

test('operator and unauthenticated accounts cannot call the reset action', function () {
    $this->actingAs($this->fixture->operatorA1)
        ->post(route('waste-management.team.send-password-reset', $this->fixture->operatorA2), [
            'user_id' => $this->fixture->operatorA2->id,
        ])->assertForbidden();

    $this->post('/logout');
    $response = $this->post(route('waste-management.team.send-password-reset', $this->fixture->operatorA2), [
        'user_id' => $this->fixture->operatorA2->id,
    ]);
    $response->assertRedirect(route('login'));
});

test('team search and pagination apply inside the unit and changing account clears history', function () {
    $actor = $this->fixture->supervisorA;
    $operator = $this->fixture->operatorA1;
    User::factory()->count(22)->create(['name' => 'Petugas Contoh', 'organization_id' => $actor->organization_id, 'role_id' => $operator->role_id, 'is_super_admin' => false]);
    $this->fixture->operatorB1->update(['name' => 'Petugas Contoh']);
    $url = route('waste-management.team.index', ['search' => 'Petugas Contoh', 'role' => $operator->role->name, 'status' => 'active', 'page' => 2]);
    $this->actingAs($actor)->get($url)->assertOk()->assertViewHas('page', fn ($page) => $page['encryptHistory'] && $page['clearHistory'])
        ->assertInertia(fn ($p) => $p->has('members', 2)->where('directory.total', 22));
    $this->get($url)->assertViewHas('page', fn ($page) => ! $page['clearHistory']);
    $this->actingAs($this->fixture->supervisorB)->get($url)->assertViewHas('page', fn ($page) => $page['clearHistory'])
        ->assertInertia(fn ($p) => $p->where('directory.total', 1)->has('members', 0));
});

test('role changes between directory and confirmation block reset delivery', function () {
    \Illuminate\Support\Facades\Notification::fake();
    $actor = $this->fixture->coordinatorA;
    $target = $this->fixture->operatorA1;
    $list = $this->actingAs($actor)->get(route('waste-management.team.index'))->assertOk()->viewData('page')['props']['members'];
    expect(collect($list)->firstWhere('id', $target->id)['can_send_reset'])->toBeTrue();
    $target->update(['role_id' => $this->fixture->supervisorA->role_id]);
    resetTarget($actor, $target)->assertRedirect()->assertSessionHas('error');
    \Illuminate\Support\Facades\Notification::assertNothingSent();
});
