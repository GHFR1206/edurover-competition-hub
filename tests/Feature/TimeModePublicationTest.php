<?php

use App\Enums\AchievementStatus;
use App\Enums\CategoryStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Arena;
use App\Models\Category;
use App\Models\Event;
use App\Models\Run;
use App\Models\Team;
use App\Models\User;
use App\Services\PublicationService;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create([
        'event_id' => $this->event->id,
        'scoring_mode' => 'time',
    ]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id]);

    $this->chief = User::factory()->create();
    $this->chief->assignRole('chief_judge');
});

/** One finished run for a fresh team. */
function finishedTimedRun(Category $category, Arena $arena, ?int $timeMs): Run
{
    $team = Team::factory()->create(['category_id' => $category->id]);

    return Run::factory()->create([
        'event_id' => $category->event_id,
        'category_id' => $category->id,
        'arena_id' => $arena->id,
        'team_id' => $team->id,
        'status' => RunStatus::Finished,
        'official_time_ms' => $timeMs,
    ]);
}

it('publishes a time-mode category without any judge score', function () {
    finishedTimedRun($this->category, $this->arena, 42_000);

    $service = app(PublicationService::class);

    expect($service->blockingReasons($this->category))->toBe([])
        ->and($service->canPublish($this->category))->toBeTrue();

    $reasons = $service->publish($this->category, $this->chief);

    expect($reasons)->toBe([])
        ->and($this->category->fresh()->status)->toBe(CategoryStatus::Published);
});

it('blocks a time-mode category when a run has no official time', function () {
    finishedTimedRun($this->category, $this->arena, null);

    $reasons = app(PublicationService::class)->blockingReasons($this->category);

    expect($reasons)->toHaveCount(1)
        ->and($reasons[0])->toContain('belum dikonfirmasi operator');
});

it('blocks a jury-mode category while an achievement is still undecided', function () {
    $this->category->update(['scoring_mode' => 'jury']);

    $run = finishedTimedRun($this->category, $this->arena, 42_000);

    // A judge's per-judge score is no longer part of the model; what blocks
    // publication is an achievement event that still needs a human decision.
    AchievementEvent::create([
        'run_id' => $run->id,
        'arena_id' => $this->arena->id,
        'sensor' => 'color',
        'value' => 'yellow',
        'device_seq' => 1,
        'received_at' => now(),
        'status' => AchievementStatus::Pending,
        'source' => 'robot',
        'label' => 'Checkpoint kuning',
    ]);

    $reasons = app(PublicationService::class)->blockingReasons($this->category);

    expect(collect($reasons)->contains(fn ($r) => str_contains($r, 'belum diputuskan')))->toBeTrue();
});

it('does not block publication for a disqualified run without a stopwatch reading', function () {
    finishedTimedRun($this->category, $this->arena, 42_000);

    $dqTeam = Team::factory()->create(['category_id' => $this->category->id]);
    Run::factory()->create([
        'event_id' => $this->category->event_id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $dqTeam->id,
        'status' => RunStatus::Dq,
        'official_time_ms' => null,
    ]);

    $service = app(PublicationService::class);

    expect($service->blockingReasons($this->category))->toBe([])
        ->and($service->canPublish($this->category))->toBeTrue();
});
