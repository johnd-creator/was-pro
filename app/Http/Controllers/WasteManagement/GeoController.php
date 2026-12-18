<?php

namespace App\Http\Controllers\WasteManagement;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeoSettingsRequest;
use App\Models\GeoSetting;
use App\Models\OperationalGeotag;
use App\Models\Role;
use App\Services\GeoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GeoController extends Controller
{
    public function __construct(private GeoService $geo) {}

    public function settings(): Response
    {
        abort_unless(auth()->user()->isSuperAdmin() && $config = $this->geo->settings(), 403);

        return Inertia::render('waste-management/GeoSettings', ['settings' => $config, 'roles' => Role::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function save(GeoSettingsRequest $request): RedirectResponse
    {
        abort_unless($this->geo->settings(), 403);
        GeoSetting::query()->create(['actor_id' => auth()->id(), 'settings' => $request->validated()]);

        return back()->with('success', 'Pengaturan lokasi disimpan.');
    }

    public function config(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => $this->geo->config()]);
    }

    public function store(string $event, string $reference): RedirectResponse
    {
        $this->append($event, $reference);

        return back()->with('success', 'Lokasi tersimpan.');
    }

    public function apiStore(string $event, string $reference): JsonResponse
    {
        $this->append($event, $reference);

        return response()->json(['success' => true, 'message' => 'Lokasi tersimpan.'], 201);
    }

    private function append(string $event, string $reference): void
    {
        $model = $this->geo->parent($event, $reference);
        abort_unless($this->geo->writable($model, $event), 403);
        $this->geo->capture($model, $event, true);
    }

    public function apiPhoto(string $tag): StreamedResponse
    {
        return $this->photo($tag);
    }

    public function photo(string $tag): StreamedResponse
    {
        abort_unless($settings = $this->geo->settings(), 404);
        $point = OperationalGeotag::query()->findOrFail($tag);
        $this->geo->parent($point->event, $point->reference_id);
        abort_unless($point->photo && $this->geo->visible($point, $settings), 404);

        return Storage::disk('local')->response($point->photo, 'lokasi.jpg', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'image/jpeg']);
    }
}
