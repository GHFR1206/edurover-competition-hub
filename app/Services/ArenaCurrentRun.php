<?php

namespace App\Services;

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\Run;

/**
 * Which run an arena should time right now (or next up).
 *
 * Shared by the device API and the achievement ingest so both agree on the
 * "current run" when a payload omits the run UUID.
 *
 * Deterministic on purpose: if an arena accidentally has two live runs, the
 * oldest scheduled one wins and the id breaks any remaining tie. Two `running`
 * runs are prevented at the operator transition; this ordering only keeps a
 * device from flipping between them.
 */
class ArenaCurrentRun
{
    public static function forArena(Arena $arena): ?Run
    {
        return Run::with(['team', 'category', 'laps'])
            ->where('arena_id', $arena->id)
            ->whereIn('status', [
                RunStatus::Running->value,
                RunStatus::Called->value,
                RunStatus::Ready->value,
                RunStatus::Scheduled->value,
            ])
            ->orderByRaw(
                'case when status in (?, ?, ?) then 0 else 1 end',
                [RunStatus::Running->value, RunStatus::Called->value, RunStatus::Ready->value],
            )
            ->orderBy('scheduled_at')
            ->orderBy('id')
            ->first();
    }
}
