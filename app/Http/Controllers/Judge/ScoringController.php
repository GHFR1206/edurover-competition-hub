<?php

namespace App\Http\Controllers\Judge;

use App\Http\Controllers\Controller;
use App\Models\AchievementEvent;
use App\Models\AchievementVote;
use App\Models\Run;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Judge landing pages: the dashboard summary and the list of runs on the
 * arenas this judge is assigned to.
 *
 * Scoring itself happens in the voting queue (`Judge\AchievementController`):
 * the robot reports physical events, the server maps them to score objects,
 * and judges vote. There is no per-judge manual score form any more.
 */
class ScoringController extends Controller
{
    public function dashboard(Request $request): View
    {
        $tasks = $this->tasks($request);

        $arenaIds = $this->arenaIds($request);

        // The voting queue is the primary work list now: count events still
        // waiting for this judge, and how many that judge already voted on.
        $openEvents = AchievementEvent::whereHas('run', fn ($q) => $q->whereIn('arena_id', $arenaIds))
            ->whereIn('status', ['unmapped', 'pending', 'tied'])
            ->count();

        $myVotes = AchievementVote::where('judge_id', $request->user()->id)->count();

        return view('judge.dashboard', [
            'pending' => $openEvents,
            'assigned' => $tasks->count(),
            'submitted' => $myVotes,
            'page' => 'remote',
            'liveArenas' => $arenaIds,
        ]);
    }

    public function index(Request $request): View
    {
        return view('judge.tasks.index', [
            'runs' => $this->tasks($request),
            'liveArenas' => $this->arenaIds($request),
        ]);
    }

    /** Runs the judge is allowed to score. */
    private function tasks(Request $request): Collection
    {
        $arenaIds = $this->arenaIds($request);

        if ($arenaIds->isEmpty()) {
            return collect();
        }

        return Run::with(['team.school', 'arena', 'category', 'scores', 'achievementEvents'])
            ->whereIn('arena_id', $arenaIds)
            ->orderByDesc('scheduled_at')
            ->get();
    }

    /** Arena ids where this judge is actively assigned. */
    private function arenaIds(Request $request): Collection
    {
        return $request->user()->arenaAssignments()
            ->where('role', 'judge')
            ->where('is_active', true)
            ->pluck('arena_id');
    }
}
