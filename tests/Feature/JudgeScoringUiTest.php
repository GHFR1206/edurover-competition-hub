<?php

use App\Enums\AchievementStatus;
use App\Enums\CategoryStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\Event;
use App\Models\Rulebook;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id]);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);
    $this->challenge = Challenge::factory()->create(['category_id' => $this->category->id]);

    $this->object = ScoreObject::factory()->create([
        'challenge_id' => $this->challenge->id,
        'name' => 'Bergerak maju',
    ]);

    $this->judge = User::factory()->create();
    $this->judge->assignRole('judge');
    ArenaAssignment::factory()->create([
        'arena_id' => $this->arena->id,
        'user_id' => $this->judge->id,
        'role' => 'judge',
        'is_active' => true,
    ]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);
});

it('renders the judge voting queue with the pending achievement', function () {
    AchievementEvent::create([
        'run_id' => $this->run->id,
        'arena_id' => $this->arena->id,
        'score_object_id' => $this->object->id,
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
        'received_at' => now(),
        'status' => AchievementStatus::Pending,
        'source' => 'robot',
        'label' => 'Bergerak maju',
    ]);

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.index'))
        ->assertOk()
        ->assertSee('Antrean Pencapaian')
        ->assertSee('Bergerak maju');
});

it('shows the run list with the pending-vote count', function () {
    AchievementEvent::create([
        'run_id' => $this->run->id,
        'arena_id' => $this->arena->id,
        'score_object_id' => $this->object->id,
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
        'received_at' => now(),
        'status' => AchievementStatus::Pending,
        'source' => 'robot',
        'label' => 'Bergerak maju',
    ]);

    $this->actingAs($this->judge)
        ->get(route('judge.tasks.index'))
        ->assertOk()
        ->assertSee('Daftar Run')
        ->assertSee('1 menunggu suara');
});

it('no longer exposes the legacy manual scoring page', function () {
    $this->actingAs($this->judge)
        ->get("/juri/run/{$this->run->uuid}/nilai")
        ->assertNotFound();

    $this->actingAs($this->judge)
        ->get('/juri/skor-saya')
        ->assertNotFound();
});

it('keeps judge pages visible on phones (no display:none regression)', function () {
    $css = file_get_contents(resource_path('css/roborace/juri.css'));

    // The responsive block must not hide the page container that every judge
    // view uses. (The original React design did, which broke scoring on phones.)
    // The design canvas is 1120px wide, so the block starts just below that.
    preg_match('/@media \(max-width: 1119px\)\s*\{(.*?)\n\}/s', $css, $match);

    expect($match)->not->toBeEmpty();

    $mobileBlock = $match[1];

    expect($mobileBlock)->not->toContain(".page {\n    display: none;")
        ->and($css)->toContain('@media (max-width: 1119px)');
});

/* -------------------------------------------- event admin scoring mode */

it('lets an event admin switch a category to time scoring', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    Rulebook::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($admin)
        ->get(route('eventadmin.setup.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->patch(route('eventadmin.setup.scoring', $this->category), ['scoring_mode' => 'time'])
        ->assertRedirect()
        ->assertSessionHas('status');

    expect($this->category->fresh()->scoring_mode)->toBe('time');
});

it('rejects an invalid scoring mode', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)
        ->patch(route('eventadmin.setup.scoring', $this->category), ['scoring_mode' => 'vibes'])
        ->assertSessionHasErrors('scoring_mode');
});

it('locks the scoring mode once the category is published', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->category->update(['status' => CategoryStatus::Published]);

    $this->actingAs($admin)
        ->patch(route('eventadmin.setup.scoring', $this->category), ['scoring_mode' => 'time'])
        ->assertSessionHasErrors('scoring_mode');

    expect($this->category->fresh()->scoring_mode)->toBe('jury');
});
