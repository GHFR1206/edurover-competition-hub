<?php

namespace App\Http\Controllers\Coach;

use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Coach view of their own teams' scores.
 *
 * Under the voting model a run has exactly one system-computed score. It is
 * shown to the owning coach as provisional until the category is published,
 * and becomes official afterwards.
 */
class ResultController extends Controller
{
    public function index(Request $request): View
    {
        $schoolId = $request->user()->coachProfile?->school_id;

        $teams = Team::with(['school', 'category'])
            ->where('school_id', $schoolId)
            ->get();

        return view('coach.results.index', ['teams' => $teams]);
    }

    public function show(Request $request, Team $team): View
    {
        abort_unless($request->user()->coachProfile?->school_id === $team->school_id, 403);

        $team->load(['school', 'category', 'certificates', 'runs.arena', 'runs.scores.lines.scoreObject']);

        $visibleRuns = $team->runs->map(function ($run) {
            // Only the single voting-derived score is ever shown. Any legacy
            // per-judge row is ignored.
            $run->setRelation('scores', $run->scores
                ->where('source', 'voting')
                ->values());

            return $run;
        });

        return view('coach.results.show', [
            'team' => $team,
            'runs' => $visibleRuns,
            'liveTeam' => $team->id,
        ]);
    }
}
