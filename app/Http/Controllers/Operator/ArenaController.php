<?php

namespace App\Http\Controllers\Operator;

use App\Enums\RunStatus;
use App\Events\RunStatusChanged;
use App\Http\Controllers\Controller;
use App\Models\Arena;
use App\Models\Run;
use App\Services\StandingsService;
use App\Services\TimingException;
use App\Services\TimingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Arena operator: manage run lifecycle on assigned arenas only.
 */
class ArenaController extends Controller
{
    public function dashboard(Request $request): View
    {
        $arenas = $this->arenas($request);

        return view('operator.dashboard', [
            'arenas' => $arenas,
            'activeRuns' => Run::with(['team.school', 'arena'])
                ->whereIn('arena_id', $arenas->pluck('id'))
                ->whereIn('status', [RunStatus::Called->value, RunStatus::Ready->value, RunStatus::Running->value])
                ->get(),
        ]);
    }

    public function index(Request $request): View
    {
        return view('operator.arenas.index', ['arenas' => $this->arenas($request)]);
    }

    public function show(Request $request, Arena $arena): View
    {
        abort_unless($this->arenas($request)->contains('id', $arena->id), 403);

        $arena->load(['runs.team.school', 'runs.category']);

        return view('operator.arenas.show', [
            'arena' => $arena,
            'runs' => $arena->runs->sortBy('scheduled_at'),
            'liveArena' => $arena->id,
        ]);
    }

    public function updateRunStatus(Request $request, Run $run): RedirectResponse
    {
        abort_unless($this->arenas($request)->contains('id', $run->arena_id), 403);

        $validated = $request->validate([
            'status' => ['required', 'in:called,ready,running,finished,dnf,dq,no_show,re_run'],
            'outcome_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $status = RunStatus::from($validated['status']);

        // One live stopwatch per arena. Two `running` runs would make
        // "current run" ambiguous for the device, so the operator must settle
        // the previous one first.
        if ($status === RunStatus::Running) {
            $other = Run::where('arena_id', $run->arena_id)
                ->whereKeyNot($run->id)
                ->where('status', RunStatus::Running)
                ->first();

            if ($other) {
                return back()->withErrors([
                    'status' => "Arena ini masih menjalankan {$other->team?->name}. Selesaikan run tersebut sebelum memulai yang baru.",
                ]);
            }
        }

        // A re-run starts a fresh attempt: the previous attempt's stopwatch,
        // laps and settlement must not leak into attempt 2. Without this the
        // "first reading wins" rule silently ignores the new start.
        if ($status === RunStatus::ReRun) {
            $run->laps()->delete();
            $run->forceFill([
                'status' => $status,
                'started_ms' => null,
                'finished_ms' => null,
                'official_time_ms' => null,
                'lap_count' => null,
                'timing_recorded_at' => null,
                'timing_source' => null,
                'timing_confirmed_at' => null,
                'timing_confirmed_by' => null,
                'started_at' => null,
                'finished_at' => null,
                'called_at' => null,
                'duration_seconds' => null,
                'outcome_reason' => $validated['outcome_reason'] ?? null,
                'operator_id' => $request->user()->id,
            ])->save();

            $run->load(['team', 'arena']);
            RunStatusChanged::dispatch($run);

            return back()->with('status', "Run disiapkan ulang untuk percobaan berikutnya ({$status->label()}).");
        }

        $run->status = $status;
        $run->outcome_reason = $validated['outcome_reason'] ?? null;

        match ($status) {
            RunStatus::Called => $run->called_at ??= now(),
            RunStatus::Running => $run->started_at ??= now(),
            default => null,
        };

        if ($status->isSettled()) {
            $run->finished_at = now();

            if ($run->started_at) {
                $run->duration_seconds = $run->started_at->diffInSeconds(now());
            }
        }

        $run->operator_id = $request->user()->id;
        $run->save();

        $run->load(['team', 'arena']);
        RunStatusChanged::dispatch($run);

        return back()->with('status', "Status run diperbarui menjadi {$status->label()}.");
    }

    /**
     * Accept a robot's raw reading as the official time.
     *
     * A team holds its own API key, so a `finish` from the robot only proposes
     * a time. The operator either accepts it or types the correct one (the
     * colour pad missed, the robot sent nonsense, or the device failed and the
     * arena stopwatch was used instead).
     */
    public function confirmTiming(Request $request, Run $run): RedirectResponse
    {
        abort_unless($this->arenas($request)->contains('id', $run->arena_id), 403);

        $validated = $request->validate([
            'official_time_ms' => ['required', 'integer', 'min:1', 'max:86400000'],
        ]);

        try {
            app(TimingService::class)->confirm(
                $run,
                (int) $validated['official_time_ms'],
                $request->user()->id,
            );
        } catch (TimingException $e) {
            return back()->withErrors(['official_time_ms' => $e->getMessage()]);
        }

        return back()->with(
            'status',
            'Waktu resmi '.StandingsService::formatMs((int) $validated['official_time_ms']).' dikonfirmasi.',
        );
    }

    /** @return Collection<int, Arena> */
    private function arenas(Request $request): Collection
    {
        $ids = $request->user()->arenaAssignments()
            ->where('role', 'operator')
            ->where('is_active', true)
            ->pluck('arena_id');

        return Arena::with('event')->whereIn('id', $ids)->get();
    }
}
