<?php

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\Event;
use App\Models\Run;
use App\Models\Score;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\User;
use App\Services\Achievement\AchievementVotingService;
use App\Services\ScoringService;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * Penalties are score objects too: a sensor-triggered or Chief-added penalty
 * event is accepted through the same voting path and subtracted from the run
 * total. There is no manual per-judge quantity form any more.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $event->id]);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);

    $this->achievement = ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'points_per_unit' => 10,
        'max_quantity' => 5,
    ]);

    $this->penalty = ScoreObject::factory()->penalty()->create([
        'challenge_id' => $challenge->id,
        'points_per_unit' => 15,
        'max_quantity' => 3,
    ]);

    $this->run = Run::factory()->create([
        'event_id' => $event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Finished,
    ]);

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

    $this->makeEvent = fn (ScoreObject $object, array $overrides = []) => AchievementEvent::create(array_merge([
        'run_id' => $this->run->id,
        'arena_id' => $this->arena->id,
        'score_object_id' => $object->id,
        'sensor' => 'color',
        'value' => 'blue',
        'device_seq' => random_int(1, 1_000_000),
        'received_at' => now(),
        'status' => AchievementStatus::Pending,
        'source' => 'robot',
        'label' => $object->name,
    ], $overrides));
});

/** Accept an event through the normal 2/3 majority. */
function acceptByVote(AchievementEvent $event, $judges, AchievementVotingService $voting): void
{
    foreach ([$judges[0], $judges[1]] as $judge) {
        $event->evidenceFiles()->create([
            'run_id' => $event->run_id,
            'uploaded_by' => $judge->id,
            'disk' => 'local',
            'path' => 'evidence/pen.jpg',
            'original_name' => 'bukti.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => 1024,
            'kind' => 'photo',
        ]);

        $voting->vote($event, $judge, 'approve');
    }
}

it('subtracts an accepted penalty from the run total', function () {
    $achievement = ($this->makeEvent)($this->achievement, ['device_seq' => 1]);
    $penalty = ($this->makeEvent)($this->penalty, ['device_seq' => 2]);

    acceptByVote($achievement, $this->judges, $this->voting);
    acceptByVote($penalty, $this->judges, $this->voting);

    $score = Score::where('run_id', $this->run->id)->firstOrFail();

    expect($score->subtotal)->toBe(10)
        ->and($score->penalty_total)->toBe(15)
        ->and($score->total)->toBe(-5);
});

it('multiplies a penalty by the number of accepted instances', function () {
    $achievement = ($this->makeEvent)($this->achievement, ['device_seq' => 1]);
    $penalty1 = ($this->makeEvent)($this->penalty, ['device_seq' => 2]);
    $penalty2 = ($this->makeEvent)($this->penalty, ['device_seq' => 3]);

    acceptByVote($achievement, $this->judges, $this->voting);
    acceptByVote($penalty1, $this->judges, $this->voting);
    acceptByVote($penalty2, $this->judges, $this->voting);

    $score = Score::where('run_id', $this->run->id)->firstOrFail();

    expect($score->penalty_total)->toBe(30)
        ->and($score->total)->toBe(-20);
});

it('lets the chief add a manual penalty when the sensor missed it', function () {
    $achievement = ($this->makeEvent)($this->achievement, ['device_seq' => 1]);
    acceptByVote($achievement, $this->judges, $this->voting);

    // No sensor fired: the Chief adds the missed penalty directly.
    $manual = ($this->makeEvent)($this->penalty, [
        'device_seq' => 0,
        'sensor' => 'manual',
        'source' => 'manual',
    ]);

    $this->voting->addManual(
        $manual,
        $this->chief,
        'Objek hilang dari lintasan tetapi sensor tidak melapor.',
    );

    $score = Score::where('run_id', $this->run->id)->firstOrFail();

    expect($score->penalty_total)->toBe(15)
        ->and($score->total)->toBe(-5);
});

it('ignores an unaccepted penalty (still pending) in the total', function () {
    ($this->makeEvent)($this->penalty, ['device_seq' => 1]);

    // Compute before anyone voted: a pending penalty contributes nothing.
    $score = app(ScoringService::class)->recalculate($this->run);

    expect($score->penalty_total)->toBe(0)
        ->and($score->total)->toBe(0);
});
