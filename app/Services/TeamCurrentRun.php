<?php

namespace App\Services;

use App\Enums\RunStatus;
use App\Models\Run;
use App\Models\Team;

/**
 * Which run a team's robot should time right now (or next up).
 *
 * Shared by the device API and the achievement ingest so both agree on the
 * "current run" when a payload omits the run UUID.
 *
 * A team may be scheduled on any arena, so the lookup crosses arenas; the
 * arena is read from the run, never from the device. Deterministic on purpose:
 * a live run wins, then the oldest scheduled one, and the id breaks any
 * remaining tie. Two `running` runs for one team are prevented at the operator
 * transition; this ordering only keeps a robot from flipping between them.
 */
class TeamCurrentRun
{
    public static function forTeam(Team $team): ?Run
    {
        return Run::with(['team', 'category', 'laps', 'arena'])
            ->where('team_id', $team->id)
            ->whereIn('status', [
                RunStatus::Running->value,
                RunStatus::Called->value,
                RunStatus::Ready->value,
                RunStatus::Scheduled->value,
            ])
            ->orderByRaw(
                'case when status = ? then 0 when status in (?, ?) then 1 else 2 end',
                [RunStatus::Running->value, RunStatus::Called->value, RunStatus::Ready->value],
            )
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->first();
    }

    /**
     * True when the run is in a state a robot may start the stopwatch for.
     *
     * The operator calls the team and marks the run ready; only then does a
     * start signal count. This keeps a team from beginning a scheduled run
     * before the arena is free.
     */
    public static function acceptsStart(Run $run): bool
    {
        return in_array($run->status, [RunStatus::Ready, RunStatus::Running], true);
    }
}
