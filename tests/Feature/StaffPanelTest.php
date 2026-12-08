<?php

use App\Models\Arena;
use App\Models\ArenaAssignment;
use App\Models\EvidenceFile;
use App\Models\Run;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(DemoSeeder::class);

    $this->user = fn (string $role) => User::where('email', "{$role}@nanorobotic.test")->firstOrFail();
});

/* --------------------------------------------------- judge panel per arena */

it('rejects a second judge on an arena so the panel stays odd', function () {
    $eventAdmin = ($this->user)('eventadmin');
    $arena = Arena::where('code', 'ARENA-1')->firstOrFail();

    // The demo dataset assigns one judge per arena, so adding a second would
    // make the panel even and give 2/3 voting no clean quorum.
    $extraJudge = User::factory()->create();
    $extraJudge->assignRole('judge');

    $this->actingAs($eventAdmin)
        ->post('/event-admin/staff', [
            'arena_id' => $arena->id,
            'user_id' => $extraJudge->id,
            'role' => 'judge',
        ])
        ->assertSessionHasErrors('user_id');

    expect(ArenaAssignment::where('arena_id', $arena->id)
        ->where('user_id', $extraJudge->id)
        ->exists())->toBeFalse();
});

it('accepts a third judge on an arena to complete the panel', function () {
    $eventAdmin = ($this->user)('eventadmin');
    $arena = Arena::where('code', 'ARENA-1')->firstOrFail();

    $second = User::factory()->create();
    $second->assignRole('judge');
    ArenaAssignment::create([
        'arena_id' => $arena->id,
        'user_id' => $second->id,
        'role' => 'judge',
        'is_active' => true,
    ]);

    $third = User::factory()->create();
    $third->assignRole('judge');

    $this->actingAs($eventAdmin)
        ->post('/event-admin/staff', [
            'arena_id' => $arena->id,
            'user_id' => $third->id,
            'role' => 'judge',
        ])
        ->assertSessionHasNoErrors();

    expect(ArenaAssignment::where('arena_id', $arena->id)
        ->where('user_id', $third->id)
        ->where('role', 'judge')
        ->exists())->toBeTrue();
});

it('computes the quorum per arena on the staff page', function () {
    $eventAdmin = ($this->user)('eventadmin');
    $arena = Arena::where('code', 'ARENA-1')->firstOrFail();

    // Give ARENA-1 a full three-judge panel; other arenas keep their single
    // demo judge. The page must report 3/2 for ARENA-1, not the event total.
    foreach (range(1, 2) as $_) {
        $judge = User::factory()->create();
        $judge->assignRole('judge');
        ArenaAssignment::create([
            'arena_id' => $arena->id,
            'user_id' => $judge->id,
            'role' => 'judge',
            'is_active' => true,
        ]);
    }

    $this->actingAs($eventAdmin)
        ->get('/event-admin/staff')
        ->assertOk()
        ->assertSee('Panel juri per arena')
        ->assertSee('Kuorum 2 dari 3 juri');
});

/* --------------------------------------------------------- evidence access */

it('denies a coach even for their own school\'s evidence', function () {
    Storage::fake('local');

    $run = Run::whereNotNull('team_id')->firstOrFail();
    $evidence = EvidenceFile::factory()->create([
        'run_id' => $run->id,
        'path' => 'evidence/secret.jpg',
        'uploaded_by' => null,
    ]);
    Storage::disk('local')->put('evidence/secret.jpg', 'binary');

    $coach = ($this->user)('coach');
    // Point the coach at the run's own school to prove the old branch is gone.
    $coach->coachProfile()->update(['school_id' => $run->team->school_id]);

    $this->actingAs($coach->fresh())
        ->get("/bukti/{$evidence->uuid}")
        ->assertForbidden();
});

it('lets the uploading judge see their own evidence', function () {
    Storage::fake('local');

    $judge = ($this->user)('juri');
    $evidence = EvidenceFile::factory()->create([
        'path' => 'evidence/mine.jpg',
        'uploaded_by' => $judge->id,
    ]);
    Storage::disk('local')->put('evidence/mine.jpg', 'binary');

    $this->actingAs($judge)
        ->get("/bukti/{$evidence->uuid}")
        ->assertOk();
});

it('lets the chief judge see any evidence', function () {
    Storage::fake('local');

    $chief = ($this->user)('chief');
    $evidence = EvidenceFile::factory()->create([
        'path' => 'evidence/any.jpg',
        'uploaded_by' => null,
    ]);
    Storage::disk('local')->put('evidence/any.jpg', 'binary');

    $this->actingAs($chief)
        ->get("/bukti/{$evidence->uuid}")
        ->assertOk();
});
