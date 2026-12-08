<?php

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\AchievementVote;
use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\Event;
use App\Models\EvidenceFile;
use App\Models\Run;
use App\Models\Score;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\User;
use App\Services\Achievement\AchievementVotingService;
use App\Services\PublicationService;
use App\Services\ScoringService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id]);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);
    $this->challenge = Challenge::factory()->create(['category_id' => $this->category->id]);

    $this->object = ScoreObject::factory()->create([
        'challenge_id' => $this->challenge->id,
        'code' => 'SD-GRIP',
        'name' => 'Ambil objek gripper',
        'type' => 'object',
        'points_per_unit' => 10,
    ]);

    $this->penalty = ScoreObject::factory()->penalty()->create([
        'challenge_id' => $this->challenge->id,
        'code' => 'SD-PENALTY',
        'points_per_unit' => 5,
    ]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);

    // Three judges on the arena: a clean 2/3 majority.
    $this->judges = collect(range(1, 3))->map(function () {
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        ArenaAssignment::factory()->create([
            'arena_id' => $this->arena->id,
            'user_id' => $judge->id,
            'role' => 'judge',
            'is_active' => true,
        ]);

        return $judge;
    });

    $this->chief = User::factory()->create();
    $this->chief->assignRole('chief_judge');

    $this->voting = app(AchievementVotingService::class);

    $this->makeEvent = function (array $overrides = []) {
        return AchievementEvent::create(array_merge([
            'run_id' => $this->run->id,
            'arena_id' => $this->arena->id,
            'score_object_id' => $this->object->id,
            'sensor' => 'color',
            'value' => 'purple',
            'sequence' => 1,
            'device_seq' => 1,
            'received_at' => now(),
            'occurred_at' => now(),
            'status' => AchievementStatus::Pending,
            'source' => 'robot',
            'label' => 'Gripper ungu',
        ], $overrides));
    };
});

/** Attach the judge's mandatory photo before an approve vote. */
function giveEvidence(AchievementEvent $event, User $judge): EvidenceFile
{
    return EvidenceFile::create([
        'achievement_event_id' => $event->id,
        'run_id' => $event->run_id,
        'uploaded_by' => $judge->id,
        'disk' => 'local',
        'path' => 'evidence/test.jpg',
        'original_name' => 'bukti.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 1024,
        'kind' => 'photo',
    ]);
}

/* ------------------------------------------------------------ photo rules */

it('refuses an approval without a photo', function () {
    $event = ($this->makeEvent)();

    expect(fn () => $this->voting->vote($event, $this->judges[0], 'approve'))
        ->toThrow(ValidationException::class);

    expect(AchievementVote::count())->toBe(0);
});

it('allows a rejection without a photo', function () {
    $event = ($this->makeEvent)();

    $this->voting->vote($event, $this->judges[0], 'reject');

    expect(AchievementVote::where('decision', 'reject')->count())->toBe(1);
});

/* --------------------------------------------------------------- majority */

it('accepts as soon as two of three judges approve', function () {
    $event = ($this->makeEvent)();

    giveEvidence($event, $this->judges[0]);
    giveEvidence($event, $this->judges[1]);

    $this->voting->vote($event, $this->judges[0], 'approve');

    expect($event->fresh()->status)->toBe(AchievementStatus::Pending);

    $this->voting->vote($event, $this->judges[1], 'approve');

    $event->refresh();

    expect($event->status)->toBe(AchievementStatus::Accepted)
        ->and($event->decided_at)->not->toBeNull();

    // The run total is recomputed immediately: 10 points × 1 accepted event.
    $score = Score::where('run_id', $this->run->id)->firstOrFail();

    expect($score->total)->toBe(10)
        ->and($score->source)->toBe('voting')
        ->and($score->judge_id)->toBeNull();
});

it('rejects as soon as two of three judges reject', function () {
    $event = ($this->makeEvent)();

    $this->voting->vote($event, $this->judges[0], 'reject');
    $this->voting->vote($event, $this->judges[1], 'reject');

    expect($event->fresh()->status)->toBe(AchievementStatus::Rejected);

    // A rejected event stays in the log with zero points.
    $score = Score::where('run_id', $this->run->id)->first();

    expect($score?->total ?? 0)->toBe(0);
});

it('refuses a late vote once the event is settled', function () {
    $event = ($this->makeEvent)();

    giveEvidence($event, $this->judges[0]);
    giveEvidence($event, $this->judges[1]);
    giveEvidence($event, $this->judges[2]);

    $this->voting->vote($event, $this->judges[0], 'approve');
    $this->voting->vote($event, $this->judges[1], 'approve');

    // Already accepted: the third judge sees a clear message instead of a
    // silent no-op, and the result cannot flip.
    expect(fn () => $this->voting->vote($event, $this->judges[2], 'reject'))
        ->toThrow(ValidationException::class);

    expect($event->fresh()->status)->toBe(AchievementStatus::Accepted)
        ->and(AchievementVote::where('achievement_event_id', $event->id)->count())->toBe(2);
});

/* -------------------------------------------------------------------- tie */

it('marks an event tied when every judge votes without a majority', function () {
    // Two active judges: one approve, one reject → no majority.
    $this->judges[2]->arenaAssignments()->update(['is_active' => false]);

    $event = ($this->makeEvent)();

    giveEvidence($event, $this->judges[0]);

    $this->voting->vote($event, $this->judges[0], 'approve');
    $this->voting->vote($event, $this->judges[1], 'reject');

    expect($event->fresh()->status)->toBe(AchievementStatus::Tied);
});

it('lets the chief settle a tied event with a reason', function () {
    $event = ($this->makeEvent)(['status' => AchievementStatus::Tied]);

    $this->voting->decide($event, $this->chief, 'accepted', 'Dua juri melihat objek terangkat.');

    $event->refresh();

    expect($event->status)->toBe(AchievementStatus::Overridden)
        ->and($event->decided_by)->toBe($this->chief->id)
        ->and($event->override_reason)->toBe('Dua juri melihat objek terangkat.')
        ->and(Score::where('run_id', $this->run->id)->firstOrFail()->total)->toBe(10);
});

it('requires a reason of at least ten characters from the chief', function () {
    $event = ($this->makeEvent)(['status' => AchievementStatus::Tied]);

    expect(fn () => $this->voting->decide($event, $this->chief, 'accepted', 'pendek'))
        ->toThrow(ValidationException::class);
});

/* ---------------------------------------------------------------- unmapped */

it('lets a judge point an unmapped event at a target', function () {
    $event = ($this->makeEvent)([
        'status' => AchievementStatus::Unmapped,
        'score_object_id' => null,
    ]);

    $this->voting->assignTarget($event, $this->object, $this->judges[0]);

    $event->refresh();

    expect($event->score_object_id)->toBe($this->object->id)
        ->and($event->status)->toBe(AchievementStatus::Pending);
});

it('refuses to vote on an event without a target', function () {
    $event = ($this->makeEvent)([
        'status' => AchievementStatus::Unmapped,
        'score_object_id' => null,
    ]);

    expect(fn () => $this->voting->vote($event, $this->judges[0], 'reject'))
        ->toThrow(ValidationException::class);
});

it('refuses a target from another challenge', function () {
    $event = ($this->makeEvent)([
        'status' => AchievementStatus::Unmapped,
        'score_object_id' => null,
    ]);

    $other = ScoreObject::factory()->create();

    expect(fn () => $this->voting->assignTarget($event, $other, $this->judges[0]))
        ->toThrow(ValidationException::class);
});

/* --------------------------------------------------------------- penalties */

it('subtracts an accepted penalty from the run total', function () {
    $achievement = ($this->makeEvent)(['device_seq' => 1, 'sequence' => 1]);
    $penalty = ($this->makeEvent)([
        'device_seq' => 2,
        'sequence' => 1,
        'score_object_id' => $this->penalty->id,
        'label' => 'Penalti',
    ]);

    giveEvidence($achievement, $this->judges[0]);
    giveEvidence($achievement, $this->judges[1]);

    $this->voting->vote($achievement, $this->judges[0], 'approve');
    $this->voting->vote($achievement, $this->judges[1], 'approve');

    $this->voting->decide($penalty, $this->chief, 'accepted', 'Objek hilang di lintasan.');

    $score = Score::where('run_id', $this->run->id)->firstOrFail();

    expect($score->subtotal)->toBe(10)
        ->and($score->penalty_total)->toBe(5)
        ->and($score->total)->toBe(5);
});

/* --------------------------------------------------------------- override */

it('keeps the computed total beside the chief override', function () {
    $event = ($this->makeEvent)();

    giveEvidence($event, $this->judges[0]);
    giveEvidence($event, $this->judges[1]);
    $this->voting->vote($event, $this->judges[0], 'approve');
    $this->voting->vote($event, $this->judges[1], 'approve');

    $score = app(ScoringService::class)->override(
        $this->run,
        $this->chief,
        7,
        'Penalti objek hilang belum terhitung.',
    );

    expect($score->total)->toBe(10)
        ->and($score->override_total)->toBe(7)
        ->and($score->effectiveTotal())->toBe(7)
        ->and($score->isOverridden())->toBeTrue();
});

/* ------------------------------------------------------------ publication */

it('blocks publication while an achievement is undecided', function () {
    ($this->makeEvent)();

    $reasons = app(PublicationService::class)->blockingReasons($this->category->fresh());

    expect(collect($reasons)->contains(fn ($r) => str_contains($r, 'belum diputuskan')))->toBeTrue();
});

it('does not block publication once every achievement is decided', function () {
    $event = ($this->makeEvent)();

    $this->voting->decide($event, $this->chief, 'accepted', 'Kejadian terlihat jelas oleh panitia.');

    $reasons = app(PublicationService::class)->blockingReasons($this->category->fresh());

    expect(collect($reasons)->contains(fn ($r) => str_contains($r, 'belum diputuskan')))->toBeFalse();
});

/* ------------------------------------------------------------------- judge */

it('refuses a vote from a judge not assigned to the arena', function () {
    $event = ($this->makeEvent)();

    $outsider = User::factory()->create();
    $outsider->assignRole('judge');

    expect(fn () => $this->voting->vote($event, $outsider, 'reject'))
        ->toThrow(ValidationException::class);
});
