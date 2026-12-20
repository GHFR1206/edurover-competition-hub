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

function pendingEvent(Run $run, string $label, int $seq = 1): AchievementEvent
{
    return AchievementEvent::create([
        'run_id' => $run->id,
        'arena_id' => $run->arena_id,
        'score_object_id' => test()->object->id,
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => $seq,
        'received_at' => now(),
        'status' => AchievementStatus::Pending,
        'source' => 'robot',
        'label' => $label,
    ]);
}

it('lists only the assigned arenas on the judge pencapaian landing page', function () {
    $otherArena = Arena::factory()->create(['event_id' => $this->event->id, 'name' => 'Arena Asing']);
    pendingEvent($this->run, 'Bergerak maju');

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.index'))
        ->assertOk()
        ->assertSee($this->arena->name)
        ->assertSee('1 menunggu suara')
        ->assertDontSee('Arena Asing')
        // The queue itself lives one level deeper now.
        ->assertDontSee('Bergerak maju');
});

it('lists the teams of an arena with their own pending counts', function () {
    $otherTeam = Team::factory()->create(['category_id' => $this->category->id]);
    Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $otherTeam->id,
        'status' => RunStatus::Ready,
    ]);
    pendingEvent($this->run, 'Bergerak maju');

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.arena', $this->arena))
        ->assertOk()
        ->assertSee($this->team->name)
        ->assertSee($otherTeam->name)
        ->assertSee('1 menunggu suara')
        ->assertSee('Tidak ada antrean');
});

it('shows only that team queue inside the arena', function () {
    $otherTeam = Team::factory()->create(['category_id' => $this->category->id]);
    $otherRun = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $otherTeam->id,
        'status' => RunStatus::Running,
    ]);
    pendingEvent($this->run, 'Bergerak maju');
    pendingEvent($otherRun, 'Milik tim lain', 2);

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.team', [$this->arena, $this->team]))
        ->assertOk()
        ->assertSee($this->team->name)
        ->assertSee('1 MENUNGGU')
        ->assertSee('Bergerak maju')
        ->assertDontSee('Milik tim lain');
});

it('blocks a judge from an arena they are not assigned to', function () {
    $otherArena = Arena::factory()->create(['event_id' => $this->event->id]);

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.arena', $otherArena))
        ->assertForbidden();

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.team', [$otherArena, $this->team]))
        ->assertForbidden();
});

it('returns 404 for a team without runs in that arena', function () {
    $stranger = Team::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.team', [$this->arena, $stranger]))
        ->assertNotFound();
});

it('keeps the voting detail page reachable and links back to the team queue', function () {
    $event = pendingEvent($this->run, 'Bergerak maju');

    $this->actingAs($this->judge)
        ->get(route('judge.achievements.show', $event))
        ->assertOk()
        ->assertSee(route('judge.achievements.team', [$this->arena, $this->team]), false);
});

it('shows the run list with the pending-vote count', function () {
    pendingEvent($this->run, 'Bergerak maju');

    $this->actingAs($this->judge)
        ->get(route('judge.tasks.index'))
        ->assertOk()
        ->assertSee('Daftar Run')
        ->assertSee('1 menunggu suara')
        ->assertSee(route('judge.achievements.team', [$this->arena, $this->team]), false);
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
