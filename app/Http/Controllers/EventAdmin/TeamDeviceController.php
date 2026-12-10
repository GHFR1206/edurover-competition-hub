<?php

namespace App\Http\Controllers\EventAdmin;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\Event;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * API keys for team robots.
 *
 * One key per team: the key is a bearer token for `/api/v1/device/*` and
 * resolves to exactly one team, so issuing or revoking a key takes effect on
 * the very next request. A team that brings several robots still uses one key
 * and distinguishes the units with the `device` label in the payload.
 *
 * The plain key is shown exactly once, on creation. Rotating replaces the
 * previous key; the old one is refused immediately.
 */
class TeamDeviceController extends Controller
{
    public function index(Request $request): View
    {
        $event = $this->event();

        $teams = Team::with(['category', 'school', 'devices'])
            ->when($event, fn ($q) => $q->whereHas('category', fn ($c) => $c->where('event_id', $event->id)))
            ->orderBy('category_id')
            ->orderBy('name')
            ->get();

        return view('event-admin.team-devices', [
            'event' => $event,
            'teams' => $teams,
            'issued' => session('issued_keys', []),
            'apiBase' => rtrim((string) config('nanorobotic.device_api_url'), '/'),
            'page' => 'devices',
        ]);
    }

    /** Issue (or rotate) the key for one team. */
    public function store(Request $request, Team $team): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $team->category?->event_id === $event->id, 403);

        $issued = DB::transaction(fn () => $this->issue($team, $request->user()->id));

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kunci API untuk {$team->name} dibuat. Salin sekarang, tidak akan ditampilkan lagi.")
            ->with('issued_keys', [$issued]);
    }

    /**
     * Issue keys for every team of the event in one go.
     *
     * 25 teams means 25 keys; typing them one by one in front of a room of
     * coaches is not realistic. All plain keys are shown once on the next
     * page load.
     */
    public function storeAll(Request $request): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event, 403);

        $teams = Team::with('category')
            ->whereHas('category', fn ($c) => $c->where('event_id', $event->id))
            ->orderBy('category_id')
            ->orderBy('name')
            ->get();

        $issued = DB::transaction(function () use ($teams, $request) {
            return $teams->map(fn (Team $team) => $this->issue($team, $request->user()->id))->all();
        });

        return redirect()->route('eventadmin.devices.index')
            ->with('status', count($issued).' kunci tim diterbitkan. Salin sekarang, tidak akan ditampilkan lagi.')
            ->with('issued_keys', $issued);
    }

    /** Revoke the key; the next request is refused. */
    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $team->category?->event_id === $event->id, 403);

        DB::transaction(function () use ($team) {
            $team->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);

            $team->writeAudit('updated', null, ['device' => null], 'Kunci API perangkat tim dicabut');
        });

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kunci API {$team->name} dicabut. Robot tidak dapat mengirim data lagi.");
    }

    /**
     * Rotate and return the plain key for one team.
     *
     * @return array{team:string, username:string, key:string}
     */
    private function issue(Team $team, ?int $userId): array
    {
        // One active key per team: rotating invalidates the old one.
        $team->devices()->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $key = Device::generateKey();

        $device = Device::create([
            'team_id' => $team->id,
            'name' => "Robot {$team->name}",
            'username' => $this->uniqueUsername($team),
            'api_key_hash' => Device::hashKey($key),
            'api_key_prefix' => Device::prefixFor($key),
            'created_by' => $userId,
        ]);

        $team->writeAudit('updated', null, ['device' => $device->username], 'Kunci API perangkat tim diterbitkan');

        return ['team' => $team->name, 'username' => $device->username, 'key' => $key];
    }

    /**
     * Team short names repeat across categories (Alpha SD 1, Alpha SMP 1), and
     * the username is shown in the audit trail, so it must be unique globally.
     */
    private function uniqueUsername(Team $team): string
    {
        $base = Device::usernameFor($team);
        $username = $base;
        $suffix = 1;

        while (Device::where('username', $username)->exists()) {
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
