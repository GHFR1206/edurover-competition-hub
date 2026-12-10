<?php

namespace App\Http\Controllers\EventAdmin;

use App\Http\Controllers\Controller;
use App\Models\Arena;
use App\Models\ArenaDevice;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * API keys for arena timing devices.
 *
 * Each arena owns one active ESP32 device key. The key is a bearer token for
 * `/api/v1/arena/*` and resolves to exactly one arena, so issuing or revoking
 * a key takes effect on the very next request -- there is no broker to
 * restart and no token file to rebuild.
 *
 * The plain key is shown exactly once, on creation. Rotating replaces the
 * previous key.
 */
class ArenaDeviceController extends Controller
{
    public function index(Request $request): View
    {
        $event = $this->event();

        $arenas = Arena::with(['activeDevice'])
            ->when($event, fn ($q) => $q->where('event_id', $event->id))
            ->orderBy('name')
            ->get();

        return view('event-admin.devices', [
            'event' => $event,
            'arenas' => $arenas,
            'plainKey' => session('plain_key'),
            'plainUsername' => session('plain_username'),
            'plainArena' => session('plain_arena'),
            'apiBase' => rtrim((string) config('nanorobotic.device_api_url'), '/'),
            'page' => 'devices',
        ]);
    }

    /** Create (or rotate) the API key for one arena. */
    public function store(Request $request, Arena $arena): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $arena->event_id === $event->id, 403);

        $plain = DB::transaction(function () use ($arena, $request) {
            // One key per arena: rotating invalidates the old one.
            $arena->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $key = ArenaDevice::generateKey();

            $device = ArenaDevice::create([
                'arena_id' => $arena->id,
                'name' => "Perangkat {$arena->name}",
                'username' => $this->uniqueUsername($arena),
                'api_key_hash' => ArenaDevice::hashKey($key),
                'api_key_prefix' => ArenaDevice::prefixFor($key),
                'created_by' => $request->user()->id,
            ]);

            $arena->update(['active_device_id' => $device->id]);

            $arena->writeAudit('updated', null, [
                'device' => $device->username,
            ], 'Kunci API perangkat arena diterbitkan');

            return ['username' => $device->username, 'key' => $key];
        });

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kunci API untuk {$arena->name} dibuat. Salin sekarang, tidak akan ditampilkan lagi.")
            ->with('plain_username', $plain['username'])
            ->with('plain_key', $plain['key'])
            ->with('plain_arena', $arena->name);
    }

    /** Revoke the key; the next request is refused. */
    public function destroy(Request $request, Arena $arena): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $arena->event_id === $event->id, 403);

        DB::transaction(function () use ($arena) {
            $arena->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $arena->update(['active_device_id' => null]);

            $arena->writeAudit('updated', null, ['device' => null], 'Kunci API perangkat arena dicabut');
        });

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kunci API {$arena->name} dicabut. Perangkat tidak dapat mengirim waktu lagi.");
    }

    /**
     * Arena codes are unique per event, but the username is shown across
     * events in the audit trail, so it must be unique globally.
     */
    private function uniqueUsername(Arena $arena): string
    {
        $base = ArenaDevice::usernameFor($arena);
        $username = $base;
        $suffix = 1;

        while (ArenaDevice::where('username', $username)->exists()) {
            $username = $base.'-'.(++$suffix);
        }

        return $username;
    }

    private function event(): ?Event
    {
        return Event::with('categories')
            ->whereIn('status', ['running', 'scheduled', 'finished'])
            ->inDisplayOrder()
            ->latest('starts_at')
            ->first()
            ?? Event::latest('starts_at')->first();
    }
}
