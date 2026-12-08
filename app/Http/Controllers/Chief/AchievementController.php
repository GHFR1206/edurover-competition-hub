<?php

namespace App\Http\Controllers\Chief;

use App\Enums\AchievementStatus;
use App\Http\Controllers\Controller;
use App\Models\AchievementEvent;
use App\Models\Event;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Services\Achievement\AchievementVotingService;
use App\Services\ScoringService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Chief Judge achievement queue: settle tied/unmapped events, add a manual
 * achievement when a sensor missed it, and override a run total.
 *
 * Every decision requires a reason (min 10 chars) and is written to the audit
 * trail. An override never overwrites the computed total.
 */
class AchievementController extends Controller
{
    public function __construct(
        private readonly AchievementVotingService $voting,
        private readonly ScoringService $scoring,
    ) {}

    public function index(Request $request): View
    {
        $event = $this->activeEvent();

        $open = AchievementEvent::with(['run.team.school', 'run.arena', 'run.category', 'scoreObject', 'votes'])
            ->when($event, fn ($q) => $q->whereHas('run', fn ($r) => $r->where('event_id', $event->id)))
            ->whereIn('status', [
                AchievementStatus::Unmapped->value,
                AchievementStatus::Pending->value,
                AchievementStatus::Tied->value,
            ])
            ->latest('received_at')
            ->get();

        $decided = AchievementEvent::with(['run.team', 'scoreObject', 'decidedBy'])
            ->when($event, fn ($q) => $q->whereHas('run', fn ($r) => $r->where('event_id', $event->id)))
            ->whereIn('status', [
                AchievementStatus::Accepted->value,
                AchievementStatus::Rejected->value,
                AchievementStatus::Overridden->value,
            ])
            ->latest('decided_at')
            ->limit(20)
            ->get();

        $runs = $event
            ? Run::with(['team.school', 'arena', 'category.challenges.scoreObjects', 'scores', 'achievementEvents'])
                ->where('event_id', $event->id)
                ->orderByDesc('scheduled_at')
                ->limit(30)
                ->get()
            : collect();

        // Score objects per run for the manual-add form. Grouped by the run's
        // category so the form can filter without a round trip per run.
        $manualTargets = $runs
            ->groupBy('category_id')
            ->map(fn ($group) => $group->first()->category?->challenges
                ->flatMap(fn ($challenge) => $challenge->scoreObjects)
                ->unique('id')
                ->values() ?? collect());

        return view('chief.achievements.index', [
            'event' => $event,
            'open' => $open,
            'decided' => $decided,
            'runs' => $runs,
            'manualTargets' => $manualTargets,
            'page' => 'achievements',
        ]);
    }

    public function show(AchievementEvent $event): View
    {
        $event->load([
            'run.team.school', 'run.arena', 'run.category.challenges.scoreObjects',
            'scoreObject', 'votes.judge', 'evidenceFiles', 'decidedBy',
        ]);

        $targets = $event->run->category->challenges()->first()?->scoreObjects ?? collect();

        return view('chief.achievements.show', [
            'event' => $event,
            'targets' => $targets,
            'page' => 'achievements',
        ]);
    }

    /** Settle an unresolved event (accept or reject). */
    public function decide(Request $request, AchievementEvent $event): RedirectResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
            'score_object_id' => ['nullable', 'integer'],
        ], [
            'reason.required' => 'Alasan keputusan wajib diisi.',
            'reason.min' => 'Alasan keputusan minimal 10 karakter.',
        ]);

        $target = $validated['score_object_id'] ? ScoreObject::find($validated['score_object_id']) : null;

        $this->voting->decide($event, $request->user(), $validated['decision'], $validated['reason'], $target);

        return back()->with('status', 'Keputusan pencapaian tersimpan.');
    }

    /** Add a manual achievement when the sensor missed the physical event. */
    public function storeManual(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'run_id' => ['required', 'integer'],
            'score_object_id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ], [
            'reason.required' => 'Alasan penambahan manual wajib diisi.',
            'reason.min' => 'Alasan minimal 10 karakter.',
        ]);

        $run = Run::with('category')->findOrFail($validated['run_id']);
        $object = ScoreObject::findOrFail($validated['score_object_id']);

        $event = AchievementEvent::create([
            'uuid' => (string) Str::uuid(),
            'run_id' => $run->id,
            'arena_id' => $run->arena_id,
            'score_object_id' => $object->id,
            'sensor' => 'manual',
            'value' => null,
            'sequence' => null,
            'device_seq' => 0,
            'received_at' => now(),
            'occurred_at' => now(),
            'status' => AchievementStatus::Pending,
            'source' => 'manual',
            'label' => $object->name.' (manual)',
            'payload' => ['reason' => $validated['reason'], 'added_by' => $request->user()->id],
        ]);

        $this->voting->addManual($event, $request->user(), $validated['reason']);

        return back()->with('status', "Pencapaian manual \"{$object->name}\" ditambahkan.");
    }

    /** Override a run total (kept beside the computed value, never on top). */
    public function overrideRun(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'run_id' => ['required', 'integer', 'exists:runs,id'],
            'override_total' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
        ], [
            'reason.required' => 'Alasan override wajib diisi.',
            'reason.min' => 'Alasan override minimal 10 karakter.',
        ]);

        $run = Run::findOrFail($validated['run_id']);

        $this->scoring->override($run, $request->user(), (int) $validated['override_total'], $validated['reason']);

        return back()->with('status', 'Override total skor tersimpan.');
    }

    private function activeEvent(): ?Event
    {
        return Event::whereIn('status', ['running', 'scheduled', 'finished'])
            ->inDisplayOrder()
            ->latest('starts_at')
            ->first()
            ?? Event::latest('starts_at')->first();
    }
}
