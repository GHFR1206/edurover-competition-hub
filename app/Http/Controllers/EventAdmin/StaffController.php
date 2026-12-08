<?php

namespace App\Http\Controllers\EventAdmin;

use App\Http\Controllers\Controller;
use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Event Admin staff page: judge panel size per level, active arena
 * assignments and the quorum each panel produces. Assignments are managed
 * here (not only in the Filament panel) because they drive which arena an
 * operator or judge can act on.
 */
class StaffController extends Controller
{
    /** Assignment role => the platform role a user must hold to get it. */
    private const ASSIGNABLE = [
        'operator' => 'arena_operator',
        'judge' => 'judge',
    ];

    public function __invoke(Request $request): View
    {
        $event = $this->event();

        $assignments = ArenaAssignment::with(['user', 'arena'])
            ->whereHas('arena', fn ($q) => $event ? $q->where('event_id', $event->id) : $q)
            ->latest()
            ->get();

        $arenas = $event ? Arena::where('event_id', $event->id)->orderBy('name')->get() : collect();

        // Panel size and quorum are per arena, not per event: each arena runs
        // its own judge panel, and the voting service counts the judges
        // actively assigned to that arena.
        $panels = $arenas->mapWithKeys(function (Arena $arena) use ($assignments) {
            $size = $assignments
                ->where('arena_id', $arena->id)
                ->where('role', 'judge')
                ->where('is_active', true)
                ->count();

            return [$arena->id => [
                'arena' => $arena,
                'panelSize' => $size,
                'quorum' => intdiv($size, 2) + 1,
                'odd' => $size % 2 === 1,
            ]];
        });

        return view('event-admin.staff', [
            'event' => $event,
            'activities' => $assignments,
            'panels' => $panels,
            'judges' => User::role('judge')->orderBy('name')->get(),
            'operators' => User::role('arena_operator')->orderBy('name')->get(),
            'chiefs' => User::role('chief_judge')->get(),
            'arenas' => $arenas,
            'page' => 'staff',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event, 404, 'Belum ada event aktif.');

        $validated = $request->validate([
            'arena_id' => ['required', 'exists:arenas,id'],
            'user_id' => ['required', 'exists:users,id'],
            'role' => ['required', Rule::in(array_keys(self::ASSIGNABLE))],
        ]);

        $arena = Arena::findOrFail($validated['arena_id']);

        abort_unless($arena->event_id === $event->id, 403, 'Arena ini bukan bagian dari event aktif.');

        $user = User::findOrFail($validated['user_id']);

        abort_unless(
            $user->hasRole(self::ASSIGNABLE[$validated['role']]),
            422,
            'Pengguna ini tidak memiliki peran tersebut.',
        );

        // A judge panel must stay odd and at most three, otherwise 2/3 majority
        // voting has no clean quorum. Re-assigning an existing assignment is a
        // no-op and never trips this guard.
        if ($validated['role'] === 'judge') {
            $alreadyAssigned = ArenaAssignment::where('arena_id', $arena->id)
                ->where('user_id', $user->id)
                ->where('role', 'judge')
                ->exists();

            $activeJudges = ArenaAssignment::where('arena_id', $arena->id)
                ->where('role', 'judge')
                ->where('is_active', true)
                ->count();

            if (! $alreadyAssigned && $activeJudges >= 3) {
                return back()->withErrors([
                    'user_id' => "{$arena->name} sudah memiliki {$activeJudges} juri aktif (maksimal 3).",
                ]);
            }

            if (! $alreadyAssigned && ($activeJudges + 1) % 2 === 0) {
                return back()->withErrors([
                    'user_id' => 'Jumlah juri per arena harus ganjil (1 atau 3).',
                ]);
            }
        }

        ArenaAssignment::firstOrCreate(
            [
                'arena_id' => $arena->id,
                'user_id' => $user->id,
                'role' => $validated['role'],
            ],
            [
                'uuid' => (string) Str::uuid(),
                'is_active' => true,
            ],
        );

        return back()->with('status', "{$user->name} ditugaskan sebagai {$validated['role']} di {$arena->name}.");
    }

    public function toggle(Request $request, ArenaAssignment $assignment): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $assignment->arena?->event_id === $event->id, 403);

        $assignment->update(['is_active' => ! $assignment->is_active]);

        return back()->with('status', 'Status penugasan diperbarui.');
    }

    public function destroy(Request $request, ArenaAssignment $assignment): RedirectResponse
    {
        $event = $this->event();

        abort_unless($event && $assignment->arena?->event_id === $event->id, 403);

        $assignment->delete();

        return back()->with('status', 'Penugasan dihapus.');
    }

    private function event(): ?Event
    {
        return Event::with('categories')
            ->whereIn('status', ['running', 'scheduled', 'finished'])
            ->inDisplayOrder()
            ->latest('starts_at')
            ->first()
            ?? Event::with('categories')->latest('starts_at')->first();
    }
}
