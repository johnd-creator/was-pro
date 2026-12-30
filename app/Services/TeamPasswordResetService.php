<?php

namespace App\Services;

use App\Models\AdministrationEvent;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;

/**
 * AK-03 assisted password recovery for the local team. An authorized staff
 * member only requests the link; the account owner sets the new password.
 * The target must satisfy the role matrix below and belong to the actor's
 * active organization. No reset tokens are ever stored in the audit trail.
 */
class TeamPasswordResetService
{
    /**
     * Target roles each actor role may help, per the AK-03 matrix.
     *
     * @var array<string, list<string>>
     */
    private const ACTOR_TO_TARGET_ROLES = [
        'coordinator' => ['operator'],
        'supervisor' => ['operator', 'coordinator'],
    ];

    public function directory(User $actor, array $filters): array
    {
        abort_unless($this->canUse($actor) && $actor->organization_id, 403);
        $search = trim($filters['search'] ?? '');
        $status = $filters['status'] ?? 'all';
        $role = $filters['role'] ?? 'all';
        $local = User::where('organization_id', $actor->organization_id);
        $roles = \App\Models\Role::whereIn('id', (clone $local)->select('role_id'))->orderBy('name')->pluck('name');
        $query = $local->when($search !== '', fn ($q) => $q->where('name', 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->when($role !== 'all', fn ($q) => $q->whereHas('role', fn ($r) => $r->where('name', $role)))
            ->when($status === 'active', fn ($q) => $q->whereHas('role', fn ($r) => $r->where('is_active', true)))
            ->when($status === 'inactive', fn ($q) => $q->whereDoesntHave('role', fn ($r) => $r->where('is_active', true)));
        $canSendReset = $actor->hasPermission('users.send_password_reset');
        $active = (clone $query)->whereHas('role', fn ($r) => $r->where('is_active', true))->count();
        $resettable = $canSendReset ? (clone $query)->whereKeyNot($actor->id)->whereNotNull('email_verified_at')->where('is_super_admin', false)
            ->whereHas('role', fn ($r) => $r->where('is_active', true)->whereIn('slug', self::ACTOR_TO_TARGET_ROLES[$actor->role?->slug] ?? []))->count() : 0;
        $result = $query->with('role:id,name,slug,level,is_active')->orderBy('name')->orderBy('id')
            ->paginate(20, ['id', 'name', 'email', 'organization_id', 'role_id', 'is_super_admin', 'email_verified_at']);
        $directory = compact('search', 'status', 'role', 'roles', 'active', 'resettable') + ['page' => $result->currentPage(), 'pages' => $result->lastPage(), 'total' => $result->total()];
        $members = $result->getCollection()->map(function (User $member) use ($actor, $canSendReset): array {
            $blockedReason = $this->eligibility($actor, $member, $canSendReset);

            return [
                'id' => $member->id,
                'name' => $member->name,
                'role' => $member->role?->name,
                'role_slug' => $member->role?->slug,
                'active' => (bool) ($member->role?->is_active ?? false),
                'email_verified' => $member->email_verified_at !== null,
                'masked_email' => $this->maskedEmail($member->email ?? ''),
                'can_send_reset' => $blockedReason === null,
                'reset_blocked_reason' => $blockedReason,
            ];
        })->all();

        return compact('directory', 'members', 'canSendReset');
    }

    /** Permission gate for the whole feature. */
    public function canUse(User $actor): bool
    {
        return $actor->hasPermission('team.view');
    }

    /**
     * Why the actor cannot send a reset to this target (null when allowed).
     */
    public function canSendTo(User $actor, User $target): ?string
    {
        return $this->eligibility($actor, $target, $actor->hasPermission('users.send_password_reset'));
    }

    private function eligibility(User $actor, User $target, bool $canSendReset): ?string
    {
        if (! $canSendReset) {
            return 'Anda tidak memiliki izin mengirim tautan reset.';
        }
        if ($actor->id === $target->id) {
            return 'Gunakan pemulihan mandiri pada halaman masuk untuk akun sendiri.';
        }
        if ($target->is_super_admin) {
            return 'Akun Super Admin hanya dapat ditangani Super Admin lain.';
        }
        if (! $target->organization_id || (string) $target->organization_id !== (string) $actor->organization_id) {
            return 'Target berada di luar organisasi Anda.';
        }
        if (! $target->role || ! $target->role->is_active) {
            return 'Peran target sedang tidak aktif.';
        }
        if (! $target->hasVerifiedEmail()) {
            return 'Alamat email target belum terverifikasi.';
        }
        $allowed = self::ACTOR_TO_TARGET_ROLES[$actor->role?->slug] ?? null;
        if ($allowed === null) {
            return 'Peran Anda belum dipetakan untuk fitur ini.';
        }
        if (! in_array($target->role->slug, $allowed, true)) {
            return 'Anda hanya dapat membantu Operator dan Koordinator di tim Anda.';
        }

        return null;
    }

    /**
     * Send the recovery link to the target's own address and record two
     * separate administration events (request and outcome).
     *
     * @return array{sent: bool, message: string}
     */
    public function send(User $actor, User $target): array
    {
        if ($reason = $this->canSendTo($actor, $target)) {
            return ['sent' => false, 'message' => $reason];
        }

        if (! $target->email) {
            $this->record($actor, $target, 'Permintaan reset ditolak', ['alasan' => 'Email tidak tersedia']);

            return ['sent' => false, 'message' => 'Email akun tidak dapat dipakai untuk pemulihan. Hubungi Admin organisasi untuk verifikasi identitas.'];
        }

        if ($message = $this->limit($actor, $target)) {
            return ['sent' => false, 'message' => $message];
        }

        $status = $this->broker()->sendResetLink(['email' => $target->email]);

        $sent = $status === Password::RESET_LINK_SENT;
        if (! $sent && $status === Password::RESET_THROTTLED) {
            $this->record($actor, $target, 'Permintaan reset ditunda', ['alasan' => 'Terlalu sering']);

            return ['sent' => false, 'message' => 'Tautan untuk pengguna ini baru saja dikirim. Minta pengguna memeriksa email terbaru.'];
        }

        $this->record($actor, $target, $sent ? 'Tautan reset dikirim' : 'Permintaan reset gagal',
            $sent ? [] : ['status' => $status]);

        return [
            'sent' => $sent,
            'message' => $sent
                ? 'Permintaan reset diterima. Minta pengguna memeriksa email.'
                : 'Permintaan reset belum dapat diproses. Coba beberapa saat lagi.',
        ];
    }

    private function broker(): PasswordBroker
    {
        $name = (string) config('auth.defaults.passwords');

        /** @var PasswordBroker $broker */
        $broker = Password::broker($name);

        return $broker;
    }

    /**
     * Simple frequency limits per actor and per target, counted from the
     * administration events recorded by this service.
     */
    private function limit(User $actor, User $target): ?string
    {
        $since = now()->subMinutes(15);
        $recent = AdministrationEvent::query()
            ->where('actor_id', $actor->id)
            ->whereIn('action', ['Tautan reset dikirim', 'Permintaan reset gagal'])
            ->where('created_at', '>=', $since)
            ->count();
        if ($recent >= 5) {
            return 'Terlalu banyak permintaan reset dalam waktu singkat. Tunggu beberapa menit.';
        }

        $recentTarget = AdministrationEvent::query()
            ->where('target_id', $target->id)
            ->where('action', 'Tautan reset dikirim')
            ->where('created_at', '>=', $since)
            ->count();
        if ($recentTarget >= 3) {
            return 'Tautan untuk pengguna ini baru saja dikirim. Minta pengguna memeriksa email terbaru.';
        }

        return null;
    }

    /**
     * Record the assisted recovery event without storing tokens or addresses.
     *
     * @param  array<string, mixed>  $changes
     */
    private function record(User $actor, User $target, string $action, array $changes = []): void
    {
        AdministrationEvent::record($target, $action, [
            ...$changes,
            'fitur' => 'reset tim',
            'organisasi' => ['id' => $actor->organization_id, 'nama' => $actor->organization?->name],
        ]);
    }

    /** Mask an address for display: na***@domain.tld */
    private function maskedEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = substr($local, 0, 2);

        return $visible.str_repeat('*', max(2, min(8, strlen($local) - 2))).'@'.$domain;
    }
}
