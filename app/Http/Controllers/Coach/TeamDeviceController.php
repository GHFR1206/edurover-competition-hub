<?php

namespace App\Http\Controllers\Coach;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\Device\TeamDeviceKeyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The team's own robot credential.
 *
 * A coach registers a school, creates a team and registers its members; the
 * robot needs an endpoint and an API key before the team can send anything from
 * Mind+/Blockly. This controller hands that credential to the coach of the team
 * that owns it, so nobody has to queue in front of the organiser's laptop.
 *
 * Rules shared with the Event Admin panel (see `TeamDeviceKeyService`):
 * - one active key per team, rotating kills the previous one,
 * - the plain key is shown once, only its hash is stored,
 * - a key cannot be rotated or revoked while the team is on the track.
 */
class TeamDeviceController extends Controller
{
    public function __construct(private readonly TeamDeviceKeyService $keys) {}

    /** Issue (or rotate) the key of the coach's own team. */
    public function store(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeam($request, $team);

        if ($this->keys->hasLiveRun($team)) {
            return back()->withErrors([
                'device' => 'Tim ini sedang di arena. Minta operator menyelesaikan run dulu sebelum kunci diputar.',
            ]);
        }

        $issued = DB::transaction(fn () => $this->keys->issue($team, $request->user()->id));

        return redirect()->route('coach.teams.show', $team)
            ->with('status', 'Kunci API baru dibuat. Salin sekarang, tidak akan ditampilkan lagi.')
            ->with('issued_key', $issued);
    }

    /** Revoke the key; the robot is refused on its next request. */
    public function destroy(Request $request, Team $team): RedirectResponse
    {
        $this->authorizeTeam($request, $team);

        if ($this->keys->hasLiveRun($team)) {
            return back()->withErrors([
                'device' => 'Tim ini sedang di arena. Minta operator menyelesaikan run dulu sebelum kunci dicabut.',
            ]);
        }

        DB::transaction(fn () => $this->keys->revoke($team, $request->user()->id));

        return redirect()->route('coach.teams.show', $team)
            ->with('status', 'Kunci API dicabut. Robot tidak dapat mengirim data lagi sampai kunci baru diterbitkan.');
    }

    /** A coach only ever touches a team of their own school. */
    private function authorizeTeam(Request $request, Team $team): void
    {
        abort_unless(
            $request->user()->coachProfile?->school_id === $team->school_id,
            403,
            'Tim ini bukan milik sekolah Anda.',
        );
    }
}
