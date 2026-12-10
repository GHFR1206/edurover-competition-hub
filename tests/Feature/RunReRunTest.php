<?php

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\Category;
use App\Models\Event;
use App\Models\Run;
use App\Models\RunLap;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id]);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);

    $this->operator = User::factory()->create();
    $this->operator->assignRole('arena_operator');
    ArenaAssignment::factory()->operator()->create([
        'arena_id' => $this->arena->id,
        'user_id' => $this->operator->id,
        'is_active' => true,
    ]);
});

it('clears timing and laps when the operator prepares a re-run', function () {
    $run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Finished,
        'started_ms' => 0,
        'finished_ms' => 42_000,
        'official_time_ms' => 42_000,
        'lap_count' => 2,
        'timing_recorded_at' => now(),
        'timing_source' => 'device',
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(2),
        'duration_seconds' => 42,
    ]);

    RunLap::factory()->create(['run_id' => $run->id, 'lap_no' => 1]);
    RunLap::factory()->create(['run_id' => $run->id, 'lap_no' => 2]);

    $this->actingAs($this->operator)
        ->patch(route('operator.runs.status', $run), [
            'status' => 're_run',
            'outcome_reason' => 'Sensor garis salah membaca.',
        ])
        ->assertRedirect();

    $run->refresh();

    // Attempt 1's stopwatch must not leak into attempt 2, otherwise "first
    // reading wins" silently ignores the new start signal.
    expect($run->started_ms)->toBeNull()
        ->and($run->finished_ms)->toBeNull()
        ->and($run->official_time_ms)->toBeNull()
        ->and($run->lap_count)->toBeNull()
        ->and($run->timing_recorded_at)->toBeNull()
        ->and($run->timing_source)->toBeNull()
        ->and($run->started_at)->toBeNull()
        ->and($run->finished_at)->toBeNull()
        ->and($run->duration_seconds)->toBeNull()
        ->and($run->status)->toBe(RunStatus::ReRun)
        ->and($run->laps()->count())->toBe(0);
});

it('accepts a fresh start after a re-run reset', function () {
    $run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Finished,
        'finished_ms' => 42_000,
        'official_time_ms' => 42_000,
        'started_at' => now()->subMinutes(5),
    ]);

    $this->actingAs($this->operator)
        ->patch(route('operator.runs.status', $run), ['status' => 're_run'])
        ->assertRedirect();

    // The operator sets the run live again; a new start may now be recorded.
    $this->actingAs($this->operator)
        ->patch(route('operator.runs.status', $run), ['status' => 'running'])
        ->assertRedirect();

    expect($run->fresh()->status)->toBe(RunStatus::Running)
        ->and($run->fresh()->finished_ms)->toBeNull();
});

it('refuses a re-run on an arena the operator does not staff', function () {
    $other = Arena::factory()->create(['event_id' => $this->event->id]);
    $run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $other->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Finished,
        'finished_ms' => 42_000,
    ]);

    $this->actingAs($this->operator)
        ->patch(route('operator.runs.status', $run), ['status' => 're_run'])
        ->assertForbidden();

    expect($run->fresh()->finished_ms)->toBe(42_000);
});

it('refuses a second running run in the same arena', function () {
    Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);

    $next = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => Team::factory()->create(['category_id' => $this->category->id])->id,
        'status' => RunStatus::Called,
        'attempt_no' => 2,
    ]);

    // Two live stopwatches would make "current run" ambiguous for the device.
    $this->actingAs($this->operator)
        ->patch(route('operator.runs.status', $next), ['status' => 'running'])
        ->assertSessionHasErrors('status');

    expect($next->fresh()->status)->toBe(RunStatus::Called);
});
