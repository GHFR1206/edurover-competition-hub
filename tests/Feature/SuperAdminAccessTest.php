<?php

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\Category;
use App\Models\Event;
use App\Models\Run;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id]);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);
    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Ready,
    ]);

    $this->superAdmin = User::factory()->create();
    $this->superAdmin->assignRole('super_admin');

    $this->eventAdmin = User::factory()->create();
    $this->eventAdmin->assignRole('event_admin');
});

/* -------------------------------------------------------------- super admin */

it('gives the super admin every permission', function () {
    $all = Permission::pluck('name')->sort()->values()->all();

    expect($this->superAdmin->getAllPermissions()->pluck('name')->sort()->values()->all())->toBe($all);
});

it('lets the super admin pass every policy, including arena-assignment rules', function () {
    expect($this->superAdmin->can('update', $this->event))->toBeTrue()
        ->and($this->superAdmin->can('delete', $this->event))->toBeTrue()
        ->and($this->superAdmin->can('update', $this->arena))->toBeTrue()
        ->and($this->superAdmin->can('update', $this->category))->toBeTrue()
        // RunPolicy::update needs run.control AND an operator assignment.
        ->and($this->superAdmin->can('update', $this->run))->toBeTrue()
        ->and($this->superAdmin->can('appeal.manage'))->toBeTrue();
});

it('does not let an inactive super admin bypass policies', function () {
    $this->superAdmin->update(['is_active' => false]);

    expect($this->superAdmin->fresh()->can('update', $this->run))->toBeFalse();
});

it('opens every role area to the super admin', function () {
    foreach ([
        'superadmin.dashboard', 'superadmin.users.index', 'superadmin.audit.index', 'superadmin.settings.index',
        'eventadmin.dashboard', 'eventadmin.schedule.index', 'eventadmin.staff.index',
        'operator.dashboard', 'judge.dashboard', 'chief.dashboard',
    ] as $route) {
        $this->actingAs($this->superAdmin)->get(route($route))->assertOk();
    }
});

it('shows the super admin every arena in the judge and operator areas without assignments', function () {
    $other = Arena::factory()->create(['event_id' => $this->event->id, 'name' => 'Arena Tanpa Penugasan']);

    $this->actingAs($this->superAdmin)
        ->get(route('judge.achievements.index'))
        ->assertOk()
        ->assertSee($this->arena->name)
        ->assertSee('Arena Tanpa Penugasan');

    $this->actingAs($this->superAdmin)
        ->get(route('judge.achievements.arena', $other))
        ->assertOk();

    $this->actingAs($this->superAdmin)
        ->get(route('operator.arenas.index'))
        ->assertOk()
        ->assertSee('Arena Tanpa Penugasan');

    $this->actingAs($this->superAdmin)
        ->get(route('operator.arenas.show', $other))
        ->assertOk();
});

it('lets the super admin run the operator status change on any arena', function () {
    $this->actingAs($this->superAdmin)
        ->patch(route('operator.runs.status', $this->run), ['status' => 'called'])
        ->assertRedirect();

    expect($this->run->fresh()->status)->toBe(RunStatus::Called);
});

/* --------------------------------------------------------------- event admin */

it('keeps the event admin on exactly its existing permissions', function () {
    expect($this->eventAdmin->getAllPermissions()->pluck('name')->sort()->values()->all())->toBe([
        'arena.manage', 'audit.view', 'challenge.manage', 'event.manage', 'evidence.view',
        'export.certificates', 'export.curation', 'export.results', 'registration.manage',
        'registration.verify', 'results.view.all', 'rulebook.lock', 'rulebook.manage',
        'run.assign', 'schedule.manage',
    ]);
});

it('lets the event admin manage events, arenas and categories', function () {
    expect($this->eventAdmin->can('update', $this->event))->toBeTrue()
        ->and($this->eventAdmin->can('update', $this->arena))->toBeTrue()
        ->and($this->eventAdmin->can('update', $this->category))->toBeTrue();
});

it('does not give the event admin the super admin bypass', function () {
    // Operating a run needs run.control plus an operator assignment.
    expect($this->eventAdmin->can('update', $this->run))->toBeFalse()
        ->and($this->eventAdmin->can('appeal.manage'))->toBeFalse()
        ->and($this->eventAdmin->can('score.approve'))->toBeFalse();
});

it('keeps the super admin only areas closed to the event admin', function () {
    foreach (['superadmin.dashboard', 'superadmin.users.index', 'superadmin.audit.index', 'superadmin.settings.index'] as $route) {
        $this->actingAs($this->eventAdmin)->get(route($route))->assertForbidden();
    }
});

it('keeps judge, operator and chief areas closed to the event admin', function () {
    foreach (['judge.dashboard', 'operator.dashboard', 'chief.dashboard'] as $route) {
        $this->actingAs($this->eventAdmin)->get(route($route))->assertForbidden();
    }
});

it('still opens the event admin area to the event admin', function () {
    foreach (['eventadmin.dashboard', 'eventadmin.schedule.index', 'eventadmin.staff.index', 'eventadmin.setup.index'] as $route) {
        $this->actingAs($this->eventAdmin)->get(route($route))->assertOk();
    }
});
