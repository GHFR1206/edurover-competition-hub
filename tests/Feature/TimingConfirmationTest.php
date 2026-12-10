<?php

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\Category;
use App\Models\Event;
use App\Models\Run;
use App\Models\Team;
use App\Models\User;
use App\Services\PublicationService;
use App\Services\StandingsService;
use App\Services\TimingException;
use App\Services\TimingService;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * A robot's stopwatch reading is only a proposal.
 *
 * The API key belongs to the team, so the operator on the arena is the one who
 * turns a reading into an official time -- either by accepting it as-is or by
 * typing the correct value when the colour pad missed.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create([
        'event_id' => $this->event->id,
        'scoring_mode' => 'time',
    ]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id]);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);

    $this->operator = User::factory()->create();
    $this->operator->assignRole('arena_operator');
    ArenaAssignment::factory()->operator()->create([
        'arena_id' => $this->arena->id,
        'user_id' => $this->operator->id,
        'is_active' => true,
    ]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Finished,
        'started_ms' => 0,
        'finished_ms' => 55_210,
        'official_time_ms' => null,
        'timing_recorded_at' => now(),
        'timing_source' => 'device',
        'finished_at' => now(),
    ]);
});

it('keeps a device reading unofficial until the operator confirms it', function () {
    expect($this->run->official_time_ms)->toBeNull()
        ->and($this->run->needsTimingConfirmation())->toBeTrue();

    $reasons = app(PublicationService::class)->blockingReasons($this->category);

    expect($reasons)->toHaveCount(1)
        ->and($reasons[0])->toContain('belum dikonfirmasi operator');
});

it('publishes once every finished run has a confirmed time', function () {
    $this->actingAs($this->operator)
        ->patch(route('operator.runs.confirm-timing', $this->run), [
            'official_time_ms' => 55_210,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $run = $this->run->fresh();

    expect($run->official_time_ms)->toBe(55_210)
        ->and($run->timing_confirmed_at)->not->toBeNull()
        ->and($run->timing_confirmed_by)->toBe($this->operator->id)
        // The robot's number was used verbatim, so the device supplied it.
        ->and($run->timing_source)->toBe('device')
        ->and($run->needsTimingConfirmation())->toBeFalse();

    expect(app(PublicationService::class)->blockingReasons($this->category))->toBe([]);
});

it('lets the operator correct a wrong device time', function () {
    $this->actingAs($this->operator)
        ->patch(route('operator.runs.confirm-timing', $this->run), [
            'official_time_ms' => 58_400,
        ])
        ->assertRedirect();

    $run = $this->run->fresh();

    expect($run->official_time_ms)->toBe(58_400)
        ->and($run->duration_seconds)->toBe(58)
        // The number that ended up official came from the operator.
        ->and($run->timing_source)->toBe('operator')
        // The raw reading is kept for the audit trail.
        ->and($run->finished_ms)->toBe(55_210);
});

it('lets the operator type a time when the robot sent nothing', function () {
    $this->run->forceFill([
        'started_ms' => null,
        'finished_ms' => null,
        'timing_recorded_at' => null,
        'timing_source' => null,
    ])->save();

    expect($this->run->fresh()->needsTimingConfirmation())->toBeTrue();

    $this->actingAs($this->operator)
        ->patch(route('operator.runs.confirm-timing', $this->run), [
            'official_time_ms' => 61_000,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $run = $this->run->fresh();

    expect($run->official_time_ms)->toBe(61_000)
        ->and($run->timing_source)->toBe('operator')
        ->and($run->needsTimingConfirmation())->toBeFalse();
});

it('rejects an empty or non-positive official time', function () {
    $this->actingAs($this->operator)
        ->patch(route('operator.runs.confirm-timing', $this->run), ['official_time_ms' => 0])
        ->assertSessionHasErrors('official_time_ms');

    $this->actingAs($this->operator)
        ->patch(route('operator.runs.confirm-timing', $this->run), [])
        ->assertSessionHasErrors('official_time_ms');

    expect($this->run->fresh()->official_time_ms)->toBeNull();
});

it('blocks an operator assigned to another arena', function () {
    $otherArena = Arena::factory()->create(['event_id' => $this->event->id]);
    $outsider = User::factory()->create();
    $outsider->assignRole('arena_operator');
    ArenaAssignment::factory()->operator()->create([
        'arena_id' => $otherArena->id,
        'user_id' => $outsider->id,
        'is_active' => true,
    ]);

    $this->actingAs($outsider)
        ->patch(route('operator.runs.confirm-timing', $this->run), ['official_time_ms' => 55_210])
        ->assertForbidden();

    expect($this->run->fresh()->official_time_ms)->toBeNull();
});

it('refuses to confirm a time for a disqualified run', function () {
    $this->run->update(['status' => RunStatus::Dq]);

    expect(fn () => app(TimingService::class)->confirm($this->run->fresh(), 55_210))
        ->toThrow(TimingException::class);
});

it('never ranks an unconfirmed device reading in the standings', function () {
    $standings = app(StandingsService::class)->forCategory($this->category);

    // The raw reading (55_210 ms) must not leak into the ranking while it is
    // still a proposal.
    expect($standings->first()['time_ms'])->not->toBe(55_210)
        ->and($standings->first()['approved'])->toBeFalse();
});

it('clears the confirmation when the operator prepares a re-run', function () {
    $this->run->forceFill([
        'official_time_ms' => 55_210,
        'timing_confirmed_at' => now(),
        'timing_confirmed_by' => $this->operator->id,
    ])->save();

    $this->actingAs($this->operator)
        ->patch(route('operator.runs.status', $this->run), [
            'status' => 're_run',
            'outcome_reason' => 'Pad hijau tidak terbaca.',
        ])
        ->assertRedirect();

    $run = $this->run->fresh();

    expect($run->official_time_ms)->toBeNull()
        ->and($run->timing_confirmed_at)->toBeNull()
        ->and($run->timing_confirmed_by)->toBeNull()
        ->and($run->status)->toBe(RunStatus::ReRun);
});
