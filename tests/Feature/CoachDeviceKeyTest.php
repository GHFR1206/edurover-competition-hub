<?php

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\Category;
use App\Models\Coach;
use App\Models\Device;
use App\Models\Event;
use App\Models\Run;
use App\Models\School;
use App\Models\Team;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * A coach issues the robot credential of their own team from the team page.
 *
 * The point of the feature: the coach registers a school, creates a team and
 * registers its members, then hands the endpoint + key to the robot program
 * without waiting for the organiser. The rules are the same as the Event Admin
 * panel, so they are asserted here: one active key, rotating kills the old one,
 * only the hash is stored, and a live run blocks the change.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    config()->set('nanorobotic.device_api_url', 'https://patuh.test');

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'A1']);

    $this->school = School::factory()->create();
    $this->team = Team::factory()->create([
        'school_id' => $this->school->id,
        'category_id' => $this->category->id,
        'short_name' => 'ALP',
    ]);

    $this->coach = User::factory()->create(['is_active' => true]);
    $this->coach->assignRole('coach');
    Coach::factory()->create([
        'user_id' => $this->coach->id,
        'school_id' => $this->school->id,
        'email' => $this->coach->email,
    ]);
});

it('shows the endpoint on the coach team page without leaking a key', function () {
    $this->actingAs($this->coach)
        ->get(route('coach.teams.show', $this->team))
        ->assertOk()
        ->assertSee('https://patuh.test/api/v1/device', false)
        ->assertSee('Authorization: Bearer', false)
        ->assertSee('Terbitkan kunci')
        ->assertDontSee('nrb_', false);
});

it('lets a coach issue a key that authenticates against the device API', function () {
    $this->actingAs($this->coach)
        ->post(route('coach.teams.device.store', $this->team))
        ->assertRedirect(route('coach.teams.show', $this->team))
        ->assertSessionHas('issued_key');

    $issued = session('issued_key');
    $device = $this->team->fresh()->activeDevice();

    expect($device)->not->toBeNull()
        ->and($device->username)->toBe($issued['username'])
        ->and($device->api_key_prefix)->toBe(Device::prefixFor($issued['key']))
        ->and($device->api_key_hash)->toBe(hash('sha256', $issued['key']))
        ->and($device->api_key_hash)->not->toBe($issued['key']);

    $this->withHeader('Authorization', 'Bearer '.$issued['key'])
        ->getJson('/api/v1/device/current-run')
        ->assertOk();
});

it('shows the plain key exactly once, on the redirect target', function () {
    $this->actingAs($this->coach)->post(route('coach.teams.device.store', $this->team));

    $key = session('issued_key')['key'];

    // The page rendered right after issuing shows it.
    $this->actingAs($this->coach)
        ->withSession(['issued_key' => session('issued_key')])
        ->get(route('coach.teams.show', $this->team))
        ->assertSee($key, false);

    // A later visit shows only the prefix, never the plain key.
    $this->actingAs($this->coach)
        ->get(route('coach.teams.show', $this->team))
        ->assertDontSee($key, false)
        ->assertSee($this->team->fresh()->activeDevice()->api_key_prefix, false);
});

it('rotating invalidates the previous key', function () {
    $this->actingAs($this->coach)->post(route('coach.teams.device.store', $this->team));
    $first = session('issued_key')['key'];

    $this->actingAs($this->coach)->post(route('coach.teams.device.store', $this->team));
    $second = session('issued_key')['key'];

    expect($second)->not->toBe($first);

    $this->withHeader('Authorization', 'Bearer '.$first)
        ->getJson('/api/v1/device/current-run')
        ->assertStatus(401);

    $this->withHeader('Authorization', 'Bearer '.$second)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();

    expect($this->team->fresh()->devices()->whereNull('revoked_at')->count())->toBe(1);
});

it('lets a coach revoke the key', function () {
    $this->actingAs($this->coach)->post(route('coach.teams.device.store', $this->team));
    $key = session('issued_key')['key'];

    $this->actingAs($this->coach)
        ->delete(route('coach.teams.device.destroy', $this->team))
        ->assertRedirect(route('coach.teams.show', $this->team));

    expect($this->team->fresh()->activeDevice())->toBeNull();

    $this->withHeader('Authorization', 'Bearer '.$key)
        ->getJson('/api/v1/device/current-run')
        ->assertStatus(401);
});

it('refuses to rotate or revoke while the team is on the track', function () {
    $this->actingAs($this->coach)->post(route('coach.teams.device.store', $this->team));
    $key = session('issued_key')['key'];

    Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Running,
    ]);

    $this->actingAs($this->coach)
        ->post(route('coach.teams.device.store', $this->team))
        ->assertSessionHasErrors('device');

    $this->actingAs($this->coach)
        ->delete(route('coach.teams.device.destroy', $this->team))
        ->assertSessionHasErrors('device');

    // The original key still works: nothing was cut off mid-mission.
    $this->withHeader('Authorization', 'Bearer '.$key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();
});

it('blocks a coach from another school', function () {
    $other = Team::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($this->coach)
        ->post(route('coach.teams.device.store', $other))
        ->assertForbidden();

    $this->actingAs($this->coach)
        ->get(route('coach.teams.show', $other))
        ->assertForbidden();

    expect($other->fresh()->activeDevice())->toBeNull();
});

it('blocks a non coach from the coach device route', function () {
    $judge = User::factory()->create(['is_active' => true]);
    $judge->assignRole('judge');

    $this->actingAs($judge)
        ->post(route('coach.teams.device.store', $this->team))
        ->assertForbidden();
});
