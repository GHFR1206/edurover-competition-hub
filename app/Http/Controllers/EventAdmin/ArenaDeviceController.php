<?php

namespace App\Http\Controllers\EventAdmin;

use App\Http\Controllers\Controller;
use App\Models\Arena;
use App\Models\ArenaDevice;
use App\Models\Event;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * MQTT credentials for arena timing devices.
 *
 * Each arena owns one active ESP32 device credential. The broker verifies the
 * username/password pair through `/api/mqtt/auth`, so issuing or revoking a
 * key takes effect immediately -- there is no token to copy into an HTTP
 * header and no broker password file to rebuild.
 *
 * The plain password is shown exactly once, on creation. Rotating replaces
 * the previous credential.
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
            'plainPassword' => session('plain_password'),
            'plainUsername' => session('plain_username'),
            'plainArena' => session('plain_arena'),
            'brokerHost' => config('nanorobotic.mqtt.public_host'),
            'brokerPort' => config('nanorobotic.mqtt.public_port'),
            'topicPrefix' => config('nanorobotic.mqtt.topic_prefix'),
            'page' => 'devices',
        ]);
    }

    /** Create (or rotate) the MQTT credential for one arena. */
    public function store(Request $request, Arena $arena): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $arena->event_id === $event->id, 403);

        $plain = DB::transaction(function () use ($arena, $request) {
            // One credential per arena: rotating invalidates the old one.
            $arena->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $password = Str::password(24, symbols: false);

            $device = ArenaDevice::create([
                'arena_id' => $arena->id,
                'name' => "Perangkat {$arena->name}",
                'username' => $this->uniqueUsername($arena),
                'password_hash' => password_hash($password, PASSWORD_BCRYPT),
                'password_prefix' => Str::substr($password, 0, 6).'…',
                'created_by' => $request->user()->id,
            ]);

            $arena->update(['active_device_id' => $device->id]);

            $arena->writeAudit('updated', null, [
                'device' => $device->username,
            ], 'Kredensial MQTT perangkat arena diterbitkan');

            return ['username' => $device->username, 'password' => $password];
        });

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kredensial MQTT untuk {$arena->name} dibuat. Salin sekarang, tidak akan ditampilkan lagi.")
            ->with('plain_username', $plain['username'])
            ->with('plain_password', $plain['password'])
            ->with('plain_arena', $arena->name);
    }

    /** Revoke the credential; the broker refuses the next connection. */
    public function destroy(Request $request, Arena $arena): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $arena->event_id === $event->id, 403);

        DB::transaction(function () use ($arena) {
            $arena->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $arena->update(['active_device_id' => null]);

            $arena->writeAudit('updated', null, ['device' => null], 'Kredensial MQTT perangkat arena dicabut');
        });

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kredensial {$arena->name} dicabut. Perangkat tidak dapat mengirim waktu lagi.");
    }

    /**
     * Arena codes are unique per event, but MQTT topics are global, so the
     * username must be unique across every event.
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
