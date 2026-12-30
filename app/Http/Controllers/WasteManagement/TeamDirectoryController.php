<?php

namespace App\Http\Controllers\WasteManagement;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendTeamPasswordResetRequest;
use App\Models\User;
use App\Services\TeamPasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TeamDirectoryController extends Controller
{
    public function __construct(private readonly TeamPasswordResetService $resets) {}

    /**
     * Local team directory for Supervisor and Coordinator (AK-03).
     */
    public function index(): Response
    {
        $actor = auth()->user();
        abort_unless($this->resets->canUse($actor), 403);

        return Inertia::render('waste-management/Team', [
            'organizationName' => $actor->organization?->name,
            'members' => $this->resets->directory($actor),
            'canSendReset' => $actor->hasPermission('users.send_password_reset'),
        ]);
    }

    /**
     * Send a one-time password reset link to a teammate.
     */
    public function sendReset(SendTeamPasswordResetRequest $request): RedirectResponse
    {
        $actor = $request->user();
        $targetId = $request->validated('user_id');

        try {
            $result = DB::transaction(function () use ($actor, $targetId): array {
                $target = User::query()->where('organization_id', $actor->organization_id)
                    ->whereKey($targetId)->lockForUpdate()->first();
                if (! $target) {
                    return ['sent' => false, 'message' => 'Anggota tim tidak tersedia. Muat ulang daftar tim.'];
                }

                return $this->resets->send($actor, $target);
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'Permintaan gagal diproses. Hubungi Admin organisasi jika masalah berlanjut.');
        }

        return back()->with($result['sent'] ? 'success' : 'error', $result['message']);
    }
}
