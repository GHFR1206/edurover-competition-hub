<?php

namespace App\Http\Controllers\EventAdmin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Team;
use App\Services\Device\TeamDeviceKeyService;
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
 *
 * The issuing/revoking rules live in `TeamDeviceKeyService` so the coach's own
 * team page behaves identically.
 */
class TeamDeviceController extends Controller
{
    public function __construct(private readonly TeamDeviceKeyService $keys) {}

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

        $issued = DB::transaction(fn () => $this->keys->issue($team, $request->user()->id));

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
     *
     * Teams that are on the track right now are skipped instead of aborting
     * the batch: their key is still in use by a robot mid-mission.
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

        $skipped = $teams->filter(fn (Team $team) => $this->keys->hasLiveRun($team));

        $issuable = $teams->reject(fn (Team $team) => $this->keys->hasLiveRun($team));

        $issued = DB::transaction(function () use ($issuable, $request) {
            return $issuable->map(fn (Team $team) => $this->keys->issue($team, $request->user()->id))->all();
        });

        $status = count($issued).' kunci tim diterbitkan. Salin sekarang, tidak akan ditampilkan lagi.';

        if ($skipped->isNotEmpty()) {
            $status .= ' '.$skipped->count().' tim dilewati karena sedang di arena: '
                .$skipped->pluck('name')->implode(', ').'.';
        }

        return redirect()->route('eventadmin.devices.index')
            ->with('status', $status)
            ->with('issued_keys', $issued);
    }

    /** Revoke the key; the next request is refused. */
    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $team->category?->event_id === $event->id, 403);

        DB::transaction(fn () => $this->keys->revoke($team, $request->user()->id));

        return redirect()->route('eventadmin.devices.index')
            ->with('status', "Kunci API {$team->name} dicabut. Robot tidak dapat mengirim data lagi.");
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
