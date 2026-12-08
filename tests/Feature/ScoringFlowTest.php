<?php

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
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

/**
 * End-to-end of the voting flow that replaced the old per-judge manual form:
 * a robot event becomes an achievement, judges vote, the run total is
 * computed, and the Chief publishes the category once nothing is pending.
 */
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
        'points_per_unit' => 10,
    ]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Finished,
        'finished_at' => now(),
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

    $this->makeEvent = fn (array $overrides = []) => AchievementEvent::create(array_merge([
        'run_id' => $this->run->id,
        'arena_id' => $this->arena->id,
        'score_object_id' => $this->object->id,
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
        'received_at' => now(),
        'status' => AchievementStatus::Pending,
        'source' => 'robot',
        'label' => 'Gripper ungu',
    ], $overrides));
});

function photoFor(AchievementEvent $event, User $judge): EvidenceFile
{
    return EvidenceFile::create([
        'achievement_event_id' => $event->id,
        'run_id' => $event->run_id,
        'uploaded_by' => $judge->id,
        'disk' => 'local',
        'path' => 'evidence/flow.jpg',
        'original_name' => 'bukti.jpg',
        'mime_type' => 'image/jpeg',
        'size_bytes' => 1024,
        'kind' => 'photo',
    ]);
}

it('computes one score per run from the accepted achievement', function () {
    $event = ($this->makeEvent)();

    photoFor($event, $this->judges[0]);
    photoFor($event, $this->judges[1]);

    $this->voting->vote($event, $this->judges[0], 'approve');
    $this->voting->vote($event, $this->judges[1], 'approve');

    $scores = Score::where('run_id', $this->run->id)->get();

    expect($scores)->toHaveCount(1)
        ->and($scores->first()->total)->toBe(10)
        ->and($scores->first()->source)->toBe('voting')
        ->and($scores->first()->judge_id)->toBeNull();
});

it('never creates a second score for the same run', function () {
    $first = ($this->makeEvent)(['device_seq' => 1]);
    $second = ($this->makeEvent)(['device_seq' => 2]);

    foreach ([$first, $second] as $event) {
        photoFor($event, $this->judges[0]);
        photoFor($event, $this->judges[1]);
        $this->voting->vote($event, $this->judges[0], 'approve');
        $this->voting->vote($event, $this->judges[1], 'approve');
    }

    // Two accepted events still yield a single row (the one-score-per-run
    // unique index would reject a second one anyway).
    expect(Score::where('run_id', $this->run->id)->count())->toBe(1)
        ->and(Score::where('run_id', $this->run->id)->first()->total)->toBe(20);
});

it('lets the chief settle a tied achievement that no majority could decide', function () {
    $event = ($this->makeEvent)();
    $this->voting->recount($event);

    // No judge voted yet, so it is still pending: the Chief may decide anyway.
    $this->voting->decide($event, $this->chief, 'accepted', 'Bukti video panitia menunjukkan objek benar-benar diambil.');

    expect($event->fresh()->status)->toBe(AchievementStatus::Overridden)
        ->and($event->fresh()->decided_by)->toBe($this->chief->id)
        ->and(Score::where('run_id', $this->run->id)->first()->total)->toBe(10);
});

it('refuses a chief decision without a reason', function () {
    $event = ($this->makeEvent)();

    expect(fn () => $this->voting->decide($event, $this->chief, 'accepted', 'pendek'))
        ->toThrow(ValidationException::class);
});

it('publishes a category only when clean', function () {
    $service = app(PublicationService::class);

    // No score row yet -> blocked.
    expect($service->blockingReasons($this->category->fresh()))->not->toBeEmpty();

    // Compute the score so the run has one.
    app(ScoringService::class)->recalculate($this->run);

    expect($service->blockingReasons($this->category->fresh()))->toBeEmpty();

    expect($service->publish($this->category->fresh(), $this->chief))->toBeEmpty()
        ->and($this->category->fresh()->isPublished())->toBeTrue();
});

it('blocks publication while an achievement is still undecided', function () {
    ($this->makeEvent)();

    app(ScoringService::class)->recalculate($this->run);

    $reasons = app(PublicationService::class)->blockingReasons($this->category->fresh());

    expect(collect($reasons)->contains(fn ($r) => str_contains($r, 'belum diputuskan')))->toBeTrue()
        ->and(app(PublicationService::class)->publish($this->category->fresh(), $this->chief))->not->toBeEmpty()
        ->and($this->category->fresh()->isPublished())->toBeFalse();
});
