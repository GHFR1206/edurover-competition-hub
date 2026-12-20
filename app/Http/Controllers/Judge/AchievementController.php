<?php

namespace App\Http\Controllers\Judge;

use App\Enums\AchievementStatus;
use App\Http\Controllers\Controller;
use App\Models\AchievementEvent;
use App\Models\AchievementVote;
use App\Models\Arena;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\TelemetryAttribute;
use App\Services\Achievement\AchievementVotingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Judge voting queue.
 *
 * A judge sees only achievement events on arenas they are actively assigned
 * to. Each event is voted once per judge; a photo is required to approve.
 */
class AchievementController extends Controller
{
    public function __construct(private readonly AchievementVotingService $voting) {}

    /** Statuses that still wait for a judge's vote. */
    private const OPEN = [
        AchievementStatus::Unmapped->value,
        AchievementStatus::Pending->value,
        AchievementStatus::Tied->value,
    ];

    /**
     * Level 1: the arenas this judge is assigned to, each with a summary of
     * its teams and the votes still waiting.
     */
    public function index(Request $request): View
    {
        $arenaIds = $this->arenaIds($request);

        $arenas = Arena::whereIn('id', $arenaIds)->orderBy('name')->get();

        $runs = Run::whereIn('arena_id', $arenaIds)->get(['id', 'arena_id', 'team_id', 'status']);

        $openByArena = AchievementEvent::with('run:id,arena_id,team_id')
            ->whereHas('run', fn ($q) => $q->whereIn('arena_id', $arenaIds))
            ->whereIn('status', self::OPEN)
            ->get()
            ->groupBy(fn ($event) => $event->run?->arena_id);

        $summaries = $arenas->mapWithKeys(function (Arena $arena) use ($runs, $openByArena) {
            $arenaRuns = $runs->where('arena_id', $arena->id);

            return [$arena->id => [
                'teams' => $arenaRuns->pluck('team_id')->unique()->count(),
                'runs' => $arenaRuns->count(),
                'live' => $arenaRuns->filter(fn ($run) => $run->status->value === 'running')->count(),
                'open' => ($openByArena[$arena->id] ?? collect())->count(),
            ]];
        });

        return view('judge.achievements.index', [
            'arenas' => $arenas,
            'summaries' => $summaries,
            'liveArenas' => $arenaIds,
            'page' => 'remote',
        ]);
    }

    /** Level 2: the teams that have runs in one arena. */
    public function arena(Request $request, Arena $arena): View
    {
        $this->authorizeArena($request, $arena);

        $runs = Run::with(['team.school', 'category', 'achievementEvents'])
            ->where('arena_id', $arena->id)
            ->orderBy('attempt_no')
            ->get();

        $teams = $runs->groupBy('team_id')->map(function (Collection $teamRuns) {
            $events = $teamRuns->flatMap->achievementEvents;
            $latest = $teamRuns->sortByDesc('attempt_no')->first();

            return [
                'team' => $latest->team,
                'category' => $latest->category,
                'latest' => $latest,
                'runs' => $teamRuns->count(),
                'open' => $events->filter(fn ($e) => in_array($e->status->value, self::OPEN, true))->count(),
                'decided' => $events->count() - $events->filter(fn ($e) => in_array($e->status->value, self::OPEN, true))->count(),
            ];
        })->sortByDesc(fn ($row) => $row['open'])->values();

        return view('judge.achievements.arena', [
            'arena' => $arena,
            'teams' => $teams,
            'liveArenas' => [$arena->id],
            'page' => 'remote',
        ]);
    }

    /** Level 3: the voting queue of one team inside one arena. */
    public function team(Request $request, Arena $arena, Team $team): View
    {
        $this->authorizeArena($request, $arena);

        $runIds = Run::where('arena_id', $arena->id)->where('team_id', $team->id)->pluck('id');

        abort_if($runIds->isEmpty(), 404);

        $events = AchievementEvent::with(['run', 'scoreObject', 'votes'])
            ->whereIn('run_id', $runIds)
            ->whereIn('status', self::OPEN)
            ->latest('received_at')
            ->get();

        $recent = AchievementEvent::with(['run', 'scoreObject', 'votes'])
            ->whereIn('run_id', $runIds)
            ->whereNotIn('status', self::OPEN)
            ->latest('decided_at')
            ->limit(15)
            ->get();

        $team->loadMissing('school');

        return view('judge.achievements.team', [
            'arena' => $arena,
            'team' => $team,
            'events' => $events,
            'recent' => $recent,
            'liveArenas' => [$arena->id],
            'page' => 'remote',
        ]);
    }

    public function show(Request $request, AchievementEvent $event): View
    {
        $this->authorizeEvent($request, $event);

        $event->load([
            'run.team.school', 'run.arena', 'run.category.challenges.scoreObjects',
            'scoreObject', 'votes.judge', 'evidenceFiles',
        ]);

        $myVote = $event->votes->firstWhere('judge_id', $request->user()->id);
        $myEvidence = $event->evidenceFiles->firstWhere('uploaded_by', $request->user()->id);

        // Candidates when the event is still unmapped: every score object in
        // the run's challenge that uses the same telemetry attribute.
        $candidates = collect();

        if ($event->status === AchievementStatus::Unmapped) {
            $candidates = $this->candidatesFor($event);
        }

        return view('judge.achievements.show', [
            'event' => $event,
            'myVote' => $myVote,
            'myEvidence' => $myEvidence,
            'candidates' => $candidates,
            'activeJudges' => $this->voting->activeJudgeCount($event),
            'quorum' => $this->voting->quorum($event),
            'liveArenas' => [$event->arena_id],
            'page' => 'remote',
        ]);
    }

    public function upload(Request $request, AchievementEvent $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $validated = $request->validate([
            'evidence_file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'evidence_file.required' => 'Pilih foto bukti terlebih dahulu.',
            'evidence_file.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'evidence_file.max' => 'Ukuran foto maksimal 10 MB.',
        ]);

        $this->voting->attachEvidence($event, $request->user(), $validated['evidence_file']);

        return back()->with('status', 'Foto bukti tersimpan.');
    }

    public function vote(Request $request, AchievementEvent $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $validated = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $this->voting->vote(
            $event,
            $request->user(),
            $validated['decision'],
            $validated['notes'] ?? null,
        );

        $label = $validated['decision'] === AchievementVote::APPROVE ? 'disetujui' : 'ditolak';

        return back()->with('status', "Suara Anda tersimpan: pencapaian {$label}.");
    }

    public function target(Request $request, AchievementEvent $event): RedirectResponse
    {
        $this->authorizeEvent($request, $event);

        $validated = $request->validate([
            'score_object_id' => ['required', 'integer'],
        ]);

        $object = ScoreObject::findOrFail($validated['score_object_id']);

        $this->voting->assignTarget($event, $object, $request->user());

        return back()->with('status', "Target ditetapkan: {$object->name}. Silakan unggah foto lalu beri suara.");
    }

    /**
     * Candidate score objects for an unmapped event.
     *
     * The attribute is recovered from the catalog by the raw `(sensor, value)`
     * pair the robot sent, so a renamed label never breaks the list.
     *
     * @return Collection<int, ScoreObject>
     */
    private function candidatesFor(AchievementEvent $event): Collection
    {
        $challenge = $event->run->category->challenges()->with('scoreObjects')->first();

        if (! $challenge) {
            return collect();
        }

        $attribute = TelemetryAttribute::query()
            ->where('sensor', $event->sensor)
            ->when(
                $event->value === null,
                fn ($q) => $q->whereNull('value'),
                fn ($q) => $q->where('value', $event->value),
            )
            ->first();

        if (! $attribute) {
            return collect();
        }

        return $challenge->scoreObjects
            ->where('telemetry_attribute_id', $attribute->id)
            ->values();
    }

    /** @return Collection<int, int> */
    private function arenaIds(Request $request): Collection
    {
        return $request->user()->assignedArenaIds('judge');
    }

    private function authorizeArena(Request $request, Arena $arena): void
    {
        abort_unless(
            $this->arenaIds($request)->contains($arena->id),
            403,
            'Anda tidak ditugaskan di arena ini.',
        );
    }

    private function authorizeEvent(Request $request, AchievementEvent $event): void
    {
        $event->loadMissing('run');

        abort_unless(
            $request->user()->assignedArenaIds('judge')->contains($event->run?->arena_id),
            403,
            'Anda tidak ditugaskan di arena ini.',
        );
    }
}
