<?php

namespace App\Http\Controllers\Judge;

use App\Enums\AchievementStatus;
use App\Http\Controllers\Controller;
use App\Models\AchievementEvent;
use App\Models\AchievementVote;
use App\Models\Run;
use App\Models\ScoreObject;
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

    public function index(Request $request): View
    {
        $arenaIds = $this->arenaIds($request);

        $events = AchievementEvent::with(['run.team.school', 'run.arena', 'run.category', 'scoreObject', 'votes'])
            ->whereHas('run', fn ($q) => $q->whereIn('arena_id', $arenaIds))
            ->whereIn('status', [
                AchievementStatus::Unmapped->value,
                AchievementStatus::Pending->value,
                AchievementStatus::Tied->value,
            ])
            ->latest('received_at')
            ->get();

        $recent = AchievementEvent::with(['run.team', 'scoreObject', 'votes'])
            ->whereHas('run', fn ($q) => $q->whereIn('arena_id', $arenaIds))
            ->whereNotIn('status', [
                AchievementStatus::Unmapped->value,
                AchievementStatus::Pending->value,
                AchievementStatus::Tied->value,
            ])
            ->latest('decided_at')
            ->limit(10)
            ->get();

        return view('judge.achievements.index', [
            'events' => $events,
            'recent' => $recent,
            'arenaIds' => $arenaIds,
            'liveArenas' => $arenaIds,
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
        return $request->user()->arenaAssignments()
            ->where('role', 'judge')
            ->where('is_active', true)
            ->pluck('arena_id');
    }

    private function authorizeEvent(Request $request, AchievementEvent $event): void
    {
        $event->loadMissing('run');

        $assigned = $request->user()->arenaAssignments()
            ->where('arena_id', $event->run?->arena_id)
            ->where('role', 'judge')
            ->where('is_active', true)
            ->exists();

        abort_unless($assigned, 403, 'Anda tidak ditugaskan di arena ini.');
    }
}
