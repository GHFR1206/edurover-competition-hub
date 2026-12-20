<?php

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Arena;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\Device;
use App\Models\Event;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\TelemetryAttribute;
use App\Models\TelemetryEvent;
use App\Models\User;
use App\Services\StandingsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TelemetryAttributeSeeder;

/**
 * HTTP transport for team robots.
 *
 * The robot authenticates with a bearer API key; the team comes from that key,
 * never from the payload. Responses keep the old MQTT `ack` shape and map to
 * HTTP status codes: accepted/ignored 200, rejected 422, retry 409.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(TelemetryAttributeSeeder::class);

    config()->set('nanorobotic.telemetry_enabled', false);
    config()->set('nanorobotic.device_rate_limit', 120);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'A1']);
    $this->team = Team::factory()->create(['category_id' => $this->category->id, 'short_name' => 'ALP']);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Ready,
    ]);

    $this->key = Device::generateKey();

    $this->device = Device::create([
        'team_id' => $this->team->id,
        'name' => 'Robot Alpha',
        'username' => 'tim-alpha',
        'api_key_hash' => Device::hashKey($this->key),
        'api_key_prefix' => Device::prefixFor($this->key),
    ]);

    $this->api = fn (string $path, array $payload = []) => $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->postJson("/api/v1/device/{$path}", $payload);
});

/* ------------------------------------------------------------ authentication */

it('accepts a valid API key and touches last_seen_at', function () {
    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk()
        ->assertJson(['ok' => true, 'outcome' => 'accepted']);

    expect($this->device->fresh()->last_seen_at)->not->toBeNull();
});

it('rejects a missing API key', function () {
    $this->getJson('/api/v1/device/current-run')
        ->assertStatus(401)
        ->assertJson(['ok' => false]);
});

it('rejects an unknown API key', function () {
    $this->withHeader('Authorization', 'Bearer nrb_tidak-ada')
        ->getJson('/api/v1/device/current-run')
        ->assertStatus(401);
});

it('rejects a revoked key', function () {
    $this->device->update(['revoked_at' => now()]);

    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/device/current-run')
        ->assertStatus(401);
});

/* --------------------------------------------------------------- current run */

it('returns the team current run with laps and start gate', function () {
    $response = $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();

    expect($response->json('run.id'))->toBe($this->run->uuid)
        ->and($response->json('run.status'))->toBe('ready')
        ->and($response->json('team.short_name'))->toBe('ALP')
        ->and($response->json('accepts_start'))->toBeTrue();
});

it('returns a null run when the team has nothing scheduled', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk()
        ->assertJsonPath('run', null)
        ->assertJsonPath('accepts_start', false);
});

it('finds a run on another arena by team, not by arena', function () {
    $otherArena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'C3']);
    $this->run->update(['arena_id' => $otherArena->id]);

    $response = $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();

    expect($response->json('run.id'))->toBe($this->run->uuid)
        ->and($response->json('run.arena'))->toBe('C3');
});

/* ------------------------------------------------------------- timing flow */

it('records start, laps and finish without making the time official', function () {
    ($this->api)('start', ['run' => $this->run->uuid, 'started_ms' => 0])
        ->assertOk()
        ->assertJson(['ok' => true, 'outcome' => 'accepted']);

    ($this->api)('laps', [
        'run' => $this->run->uuid,
        'laps' => [
            ['lap_no' => 1, 'lap_ms' => 12_000],
            ['lap_no' => 2, 'lap_ms' => 13_500],
        ],
    ])->assertOk();

    $response = ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 26_000])
        ->assertOk();

    // A team holds its own key, so the robot may only propose a time.
    expect($response->json('outcome'))->toBe('accepted')
        ->and($response->json('run.official_time_ms'))->toBeNull()
        ->and($response->json('run.timing_confirmed'))->toBeFalse();

    $run = $this->run->fresh();

    expect($run->status)->toBe(RunStatus::Finished)
        ->and($run->finished_ms)->toBe(26_000)
        ->and($run->official_time_ms)->toBeNull()
        ->and($run->timing_confirmed_at)->toBeNull()
        ->and($run->timing_source)->toBe('device')
        ->and($run->laps)->toHaveCount(2)
        ->and($run->laps->last()->cumulative_ms)->toBe(25_500);
});

it('accepts a one-shot timing payload', function () {
    $response = ($this->api)('timing', [
        'run' => $this->run->uuid,
        'started_ms' => 0,
        'finished_ms' => 41_250,
        'laps' => [['lap_ms' => 20_000], ['lap_ms' => 21_250]],
    ])->assertOk();

    expect($response->json('run.finished_ms'))->toBe(41_250)
        ->and($response->json('run.lap_count'))->toBe(2)
        ->and($response->json('run.official_time_ms'))->toBeNull();
});

it('falls back to the team current run when no run id is given', function () {
    $response = ($this->api)('start', ['started_ms' => 0])->assertOk();

    expect($response->json('run_id'))->toBe($this->run->uuid);
    expect($this->run->fresh()->status)->toBe(RunStatus::Running);
});

it('is idempotent when the device replays its buffer', function () {
    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000])->assertOk();

    $replay = ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000])
        ->assertOk();

    expect($replay->json('first_seen'))->toBeFalse()
        ->and($replay->json('run.finished_ms'))->toBe(30_000);

    // A conflicting later reading never overwrites the first one.
    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 12_000])
        ->assertStatus(422);

    expect($this->run->fresh()->finished_ms)->toBe(30_000);
});

it('rejects a new reading for an already finished run', function () {
    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000])->assertOk();

    // A stale start from a device that was not reset must not reopen the run.
    ($this->api)('start', ['run' => $this->run->uuid, 'started_ms' => 0])
        ->assertStatus(422)
        ->assertJson(['outcome' => 'rejected']);

    expect($this->run->fresh()->status)->toBe(RunStatus::Finished);
});

it('keeps lap numbers unique on retry', function () {
    $payload = ['run' => $this->run->uuid, 'laps' => [['lap_no' => 1, 'lap_ms' => 9_000]]];

    ($this->api)('laps', $payload)->assertOk();
    ($this->api)('laps', $payload)->assertOk();

    expect($this->run->fresh()->laps)->toHaveCount(1);
});

/* ------------------------------------------------------------- start gate */

it('asks the robot to retry while the run is still scheduled', function () {
    $this->run->update(['status' => RunStatus::Scheduled]);

    ($this->api)('start', ['run' => $this->run->uuid, 'started_ms' => 0])
        ->assertStatus(409)
        ->assertJson(['outcome' => 'retry']);

    expect($this->run->fresh()->status)->toBe(RunStatus::Scheduled)
        ->and($this->run->fresh()->started_ms)->toBeNull();
});

it('accepts a start once the operator marks the run ready', function () {
    $this->run->update(['status' => RunStatus::Ready]);

    ($this->api)('start', ['run' => $this->run->uuid, 'started_ms' => 0])->assertOk();

    expect($this->run->fresh()->status)->toBe(RunStatus::Running);
});

/* ---------------------------------------------------------------- isolation */

it('never lets one team write into another team run', function () {
    $otherTeam = Team::factory()->create(['category_id' => $this->category->id]);
    $otherRun = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $otherTeam->id,
        'status' => RunStatus::Ready,
    ]);

    ($this->api)('finish', ['run' => $otherRun->uuid, 'finished_ms' => 10_000])
        ->assertStatus(422)
        ->assertJson([
            'outcome' => 'rejected',
            'error' => 'Tidak ada run aktif untuk tim ini.',
        ]);

    expect($otherRun->fresh()->finished_ms)->toBeNull();
});

it('asks the device to retry when the team has no live run', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    ($this->api)('finish', ['finished_ms' => 10_000])
        ->assertStatus(409)
        ->assertJson(['outcome' => 'retry']);
});

/* ---------------------------------------------------------- invalid payloads */

it('rejects an invalid timing payload', function () {
    ($this->api)('finish', ['run' => $this->run->uuid])->assertStatus(422);
    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 0])->assertStatus(422);
    ($this->api)('laps', ['run' => $this->run->uuid, 'laps' => []])->assertStatus(422);
    ($this->api)('laps', ['run' => $this->run->uuid, 'laps' => [['lap_ms' => -5]]])->assertStatus(422);
});

it('rejects malformed JSON', function () {
    $this->call('POST', '/api/v1/device/finish', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$this->key,
    ], '{bukan json')
        ->assertStatus(422)
        ->assertJson([
            'ok' => false,
            'outcome' => 'rejected',
            'error' => 'Payload bukan JSON yang valid.',
        ]);
});

it('rejects a finish that is not after the recorded start', function () {
    ($this->api)('start', ['run' => $this->run->uuid, 'started_ms' => 5_000])->assertOk();

    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 4_000])
        ->assertStatus(422)
        ->assertJson(['error' => 'Waktu finish harus lebih besar dari waktu start.']);
});

it('refuses timing for a disqualified run', function () {
    $this->run->update(['status' => RunStatus::Dq]);

    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000])
        ->assertStatus(422);

    expect($this->run->fresh()->status)->toBe(RunStatus::Dq);
});

/* ---------------------------------------------------------------- telemetry */

it('drops telemetry while the feature flag is off', function () {
    ($this->api)('telemetry', ['event' => 'battery', 'metrics' => ['volt' => 7.4]])
        ->assertOk()
        ->assertJson(['outcome' => 'ignored']);

    expect(TelemetryEvent::count())->toBe(0);
});

it('stores telemetry when the feature flag is on', function () {
    config()->set('nanorobotic.telemetry_enabled', true);

    ($this->api)('telemetry', [
        'run' => $this->run->uuid,
        'event' => 'battery',
        'metrics' => ['volt' => 7.4, 'amp' => 1.2],
        'occurred_ms' => 5_000,
    ])->assertOk()->assertJson(['outcome' => 'accepted']);

    $event = TelemetryEvent::first();

    expect($event)->not->toBeNull()
        ->and($event->event_type)->toBe('device.battery')
        ->and($event->team_id)->toBe($this->team->id)
        ->and($event->arena_id)->toBe($this->arena->id)
        ->and($event->run_id)->toBe($this->run->id)
        ->and($event->payload['metrics']['volt'])->toBe(7.4);
});

it('keeps telemetry attributable to the team without a live run', function () {
    config()->set('nanorobotic.telemetry_enabled', true);
    $this->run->update(['status' => RunStatus::Finished]);

    ($this->api)('telemetry', ['event' => 'battery', 'metrics' => ['volt' => 7.2]])
        ->assertOk();

    expect(TelemetryEvent::first()->team_id)->toBe($this->team->id)
        ->and(TelemetryEvent::first()->arena_id)->toBeNull();
});

/* ------------------------------------------------------- achievement events */

it('maps a robot event to a score object and opens it for voting', function () {
    $this->run->update(['status' => RunStatus::Running, 'started_at' => now()->subMinute()]);
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    $attribute = TelemetryAttribute::where('sensor', 'color')->where('value', 'purple')->firstOrFail();

    $object = ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => $attribute->id,
        'code' => 'SD-GRIP',
        'points_per_unit' => 10,
    ]);

    $response = ($this->api)('events', [
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
        'seq' => 1,
    ])->assertOk()->assertJson(['outcome' => 'accepted']);

    $event = AchievementEvent::firstOrFail();

    expect($event->run_id)->toBe($this->run->id)
        ->and($event->arena_id)->toBe($this->arena->id)
        ->and($event->score_object_id)->toBe($object->id)
        ->and($event->status)->toBe(AchievementStatus::Pending)
        ->and($event->source)->toBe('robot')
        ->and($event->device_seq)->toBe(1);

    expect($response->json('event_id'))->toBe($event->uuid);
});

it('treats a redelivery as already received', function () {
    $this->run->update(['status' => RunStatus::Running]);
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    $attribute = TelemetryAttribute::where('sensor', 'color')->where('value', 'purple')->firstOrFail();
    ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => $attribute->id,
    ]);

    ($this->api)('events', ['sensor' => 'color', 'value' => 'purple', 'device_seq' => 7])->assertOk();

    ($this->api)('events', ['sensor' => 'color', 'value' => 'purple', 'device_seq' => 7])
        ->assertOk()
        ->assertJson(['outcome' => 'ignored']);

    expect(AchievementEvent::count())->toBe(1);
});

it('keeps two robots of one team apart by their device label', function () {
    $this->run->update(['status' => RunStatus::Running]);
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    $attribute = TelemetryAttribute::where('sensor', 'color')->where('value', 'purple')->firstOrFail();
    ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => $attribute->id,
    ]);

    // Both robots count from 1; the device label keeps the sequences apart.
    ($this->api)('events', ['sensor' => 'color', 'value' => 'purple', 'device_seq' => 1, 'device' => 'robot-a'])
        ->assertOk();
    ($this->api)('events', ['sensor' => 'color', 'value' => 'purple', 'device_seq' => 1, 'device' => 'robot-b'])
        ->assertOk()
        ->assertJson(['outcome' => 'accepted']);

    expect(AchievementEvent::count())->toBe(2);
});

it('rejects an event when the team has no live run', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    ($this->api)('events', ['sensor' => 'color', 'value' => 'purple', 'device_seq' => 1])
        ->assertStatus(422)
        ->assertJson(['outcome' => 'rejected']);

    expect(AchievementEvent::count())->toBe(0)
        ->and(TelemetryEvent::where('event_type', 'achievement.rejected')->count())->toBe(1);
});

it('rejects an event for a settled run even when its uuid is sent', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    ($this->api)('events', [
        'run' => $this->run->uuid,
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
    ])->assertStatus(422);

    expect(AchievementEvent::count())->toBe(0);
});

it('rejects an event aimed at another team run', function () {
    $otherTeam = Team::factory()->create(['category_id' => $this->category->id]);
    $otherRun = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $otherTeam->id,
        'status' => RunStatus::Running,
    ]);

    ($this->api)('events', [
        'run' => $otherRun->uuid,
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
    ])->assertStatus(422);

    expect(AchievementEvent::count())->toBe(0);
});

it('rejects a payload without sensor or device_seq', function () {
    ($this->api)('events', ['value' => 'purple'])
        ->assertStatus(422)
        ->assertJson(['outcome' => 'rejected']);
});

it('marks an event unmapped when the attribute is not in the catalog', function () {
    $this->run->update(['status' => RunStatus::Running]);

    ($this->api)('events', ['sensor' => 'ultrasonic', 'value' => 'far', 'device_seq' => 1])
        ->assertOk()
        ->assertJson(['outcome' => 'accepted']);

    $event = AchievementEvent::firstOrFail();

    expect($event->status)->toBe(AchievementStatus::Unmapped)
        ->and($event->score_object_id)->toBeNull();
});

it('marks an event unmapped when two objects share the attribute', function () {
    $this->run->update(['status' => RunStatus::Running]);
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    $attribute = TelemetryAttribute::where('sensor', 'color')->where('value', 'blue')->firstOrFail();

    foreach (['SD-DELIVER', 'SD-PENALTY-LOST'] as $code) {
        ScoreObject::factory()->create([
            'challenge_id' => $challenge->id,
            'telemetry_attribute_id' => $attribute->id,
            'code' => $code,
        ]);
    }

    $response = ($this->api)('events', ['sensor' => 'color', 'value' => 'blue', 'device_seq' => 1])
        ->assertOk();

    expect(AchievementEvent::firstOrFail()->status)->toBe(AchievementStatus::Unmapped)
        ->and($response->json('candidates'))->toHaveCount(2);
});

it('rejects a device_seq that overflows the column', function () {
    $this->run->update(['status' => RunStatus::Running]);

    ($this->api)('events', [
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 9223372036854775808,
    ])->assertStatus(422);

    expect(AchievementEvent::count())->toBe(0);
});

/* -------------------------------------------------------------- rate limit */

it('throttles a single device without capping another', function () {
    config()->set('nanorobotic.device_rate_limit', 2);

    ($this->api)('start', ['started_ms' => 0])->assertOk();
    ($this->api)('start', ['started_ms' => 0])->assertOk();
    ($this->api)('start', ['started_ms' => 0])->assertStatus(429);

    // A second device (its own key) is unaffected.
    $otherKey = Device::generateKey();
    Device::create([
        'team_id' => $this->team->id,
        'name' => 'Robot Alpha 2',
        'username' => 'tim-alpha-2',
        'api_key_hash' => Device::hashKey($otherKey),
        'api_key_prefix' => Device::prefixFor($otherKey),
    ]);

    $this->withHeader('Authorization', 'Bearer '.$otherKey)
        ->postJson('/api/v1/device/start', ['started_ms' => 0])
        ->assertOk();
});

/* ------------------------------------------------------ credential management */

it('lets an event admin issue and revoke a team key', function () {
    // A team's key can only be changed while it is off the track.
    $this->run->update(['status' => RunStatus::Scheduled]);

    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)
        ->get(route('eventadmin.devices.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store', $this->team))
        ->assertRedirect(route('eventadmin.devices.index'))
        ->assertSessionHas('issued_keys');

    $team = $this->team->fresh();
    $device = $team->activeDevice();
    $key = session('issued_keys')[0]['key'];

    expect($device)->not->toBeNull()
        ->and($device->username)->toBe(session('issued_keys')[0]['username'])
        ->and($device->verifyApiKey($key))->toBeTrue()
        ->and($device->api_key_hash)->toBe(hash('sha256', $key));

    // The issued key actually authenticates against the device API.
    $this->withHeader('Authorization', 'Bearer '.$key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();

    $this->actingAs($admin)
        ->delete(route('eventadmin.devices.destroy', $this->team))
        ->assertRedirect(route('eventadmin.devices.index'));

    expect($team->activeDevice())->toBeNull()
        ->and($device->fresh()->revoked_at)->not->toBeNull();
});

it('rotating a key invalidates the previous one', function () {
    $this->run->update(['status' => RunStatus::Scheduled]);

    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->team));
    $firstKey = session('issued_keys')[0]['key'];

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->team));
    $secondKey = session('issued_keys')[0]['key'];

    expect($secondKey)->not->toBe($firstKey);

    $this->withHeader('Authorization', 'Bearer '.$firstKey)
        ->getJson('/api/v1/device/current-run')
        ->assertStatus(401);

    $this->withHeader('Authorization', 'Bearer '.$secondKey)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();
});

it('issues keys for every team in one action', function () {
    $this->run->update(['status' => RunStatus::Scheduled]);

    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    Team::factory()->count(3)->create(['category_id' => $this->category->id]);

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store-all'))
        ->assertRedirect(route('eventadmin.devices.index'))
        ->assertSessionHas('issued_keys', fn ($keys) => count($keys) === 4);

    expect(Device::whereNull('revoked_at')->count())->toBe(4);

    // Every issued key authenticates.
    foreach (session('issued_keys') as $item) {
        $this->withHeader('Authorization', 'Bearer '.$item['key'])
            ->getJson('/api/v1/device/current-run')
            ->assertOk();
    }
});

it('blocks a non event admin from issuing keys', function () {
    $coach = User::factory()->create();
    $coach->assignRole('coach');

    $this->actingAs($coach)
        ->post(route('eventadmin.devices.store', $this->team))
        ->assertForbidden();
});

it('refuses to rotate or revoke an event admin key while the team is on the track', function () {
    $this->run->update(['status' => RunStatus::Scheduled]);

    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->team));
    $key = session('issued_keys')[0]['key'];

    $this->run->update(['status' => RunStatus::Ready]);

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store', $this->team))
        ->assertSessionHasErrors('device');

    $this->actingAs($admin)
        ->delete(route('eventadmin.devices.destroy', $this->team))
        ->assertSessionHasErrors('device');

    // Nothing was cut off: the key still authenticates.
    $this->withHeader('Authorization', 'Bearer '.$key)
        ->getJson('/api/v1/device/current-run')
        ->assertOk();
});

it('skips teams on the track when issuing keys for every team', function () {
    $this->run->update(['status' => RunStatus::Scheduled]);

    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $busy = Team::factory()->create(['category_id' => $this->category->id, 'name' => 'Tim Sibuk']);

    Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $busy->id,
        'status' => RunStatus::Running,
    ]);

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store-all'))
        ->assertRedirect(route('eventadmin.devices.index'))
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'Tim Sibuk'));

    // The team on the track keeps no key, the others all get one.
    expect($busy->fresh()->activeDevice())->toBeNull()
        ->and($this->team->fresh()->activeDevice())->not->toBeNull();
});

/* ------------------------------------------------------- time-based standings */

it('ranks a time-mode category by the fastest confirmed run', function () {
    $this->category->update(['scoring_mode' => 'time']);

    $slowTeam = Team::factory()->create(['category_id' => $this->category->id]);

    Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $slowTeam->id,
        'status' => RunStatus::Finished,
        'official_time_ms' => 75_000,
    ]);

    $this->run->update([
        'status' => RunStatus::Finished,
        'official_time_ms' => 61_000,
    ]);

    $standings = app(StandingsService::class)->forCategory($this->category->fresh());

    expect($standings->first()['team']->id)->toBe($this->team->id)
        ->and($standings->first()['time_ms'])->toBe(61_000)
        ->and($standings->last()['team']->id)->toBe($slowTeam->id);
});

it('refuses to start a second run while another is running in the arena', function () {
    $otherTeam = Team::factory()->create(['category_id' => $this->category->id]);
    $otherRun = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $otherTeam->id,
        'status' => RunStatus::Running,
        'attempt_no' => 2,
    ]);

    ($this->api)('start', ['run' => $this->run->uuid, 'started_ms' => 0])
        ->assertStatus(422)
        ->assertJson(['outcome' => 'rejected']);

    expect($this->run->fresh()->status)->toBe(RunStatus::Ready)
        ->and($otherRun->fresh()->status)->toBe(RunStatus::Running);
});

it('rejects an invalid run identifier before recording timing', function () {
    ($this->api)('start', ['run' => [], 'started_ms' => 0])->assertUnprocessable();
    expect($this->run->fresh()->status)->toBe(RunStatus::Ready);
});

it('rejects telemetry addressed to an unknown run', function () {
    config()->set('nanorobotic.telemetry_enabled', true);
    ($this->api)('telemetry', ['run' => (string) Illuminate\Support\Str::uuid()])->assertUnprocessable();
    expect(TelemetryEvent::count())->toBe(0);
});

it('allows one red inspection per run and only proposes later distinct penalties', function () {
    Illuminate\Support\Facades\Event::fake([App\Events\AchievementProposed::class]);
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    $object = ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => TelemetryAttribute::whereSensor('color')->whereValue('red')->firstOrFail()->id,
        'type' => 'penalty',
        'points_per_unit' => 5,
    ]);
    $red = ['sensor' => 'color', 'value' => 'red', 'device' => 'edurover', 'device_seq' => 4];
    ($this->api)('events', $red)->assertOk()->assertJsonPath('status', 'red_check')->assertJsonPath('candidates', []);
    ($this->api)('events', $red)->assertOk()->assertJsonPath('outcome', 'ignored');
    Illuminate\Support\Facades\Event::assertNotDispatched(App\Events\AchievementProposed::class);
    $check = AchievementEvent::sole();
    expect($check->score_object_id)->toBeNull()
        ->and($check->decided_at)->not->toBeNull()
        ->and($check->isAccepted())->toBeFalse()
        ->and($check->isOpen())->toBeFalse();

    $red['device_seq']++;
    ($this->api)('events', $red)->assertOk()->assertJsonPath('status', 'pending');
    expect(AchievementEvent::whereDeviceSeq(5)->sole()->score_object_id)->toBe($object->id);
    Illuminate\Support\Facades\Event::assertDispatchedTimes(App\Events\AchievementProposed::class, 1);

    $next = Run::createNextAttempt($this->run->only('event_id', 'team_id', 'category_id', 'arena_id') + ['status' => RunStatus::Ready]);
    ($this->api)('events', $red + ['run' => $next->uuid])->assertOk()->assertJsonPath('status', 'red_check');
});

it('keeps a red checkpoint eligible for points on the first reading', function () {
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => TelemetryAttribute::whereSensor('color')->whereValue('red')->firstOrFail()->id,
        'type' => 'checkpoint',
    ]);
    ($this->api)('events', ['sensor' => 'color', 'value' => 'red', 'device_seq' => 1])
        ->assertOk()->assertJsonPath('status', 'pending');
});

it('scores confirmed penalties independently across two red encounters', function ($first, $second, $cost) {
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => TelemetryAttribute::whereSensor('color')->whereValue('red')->firstOrFail()->id,
        'type' => 'penalty', 'points_per_unit' => 5, 'max_quantity' => null,
    ]);
    $red = ['sensor' => 'color', 'value' => 'red', 'device' => 'rover'];
    foreach ([4 => $first, 8 => $second] as $id => $result) {
        $pair = $red + ['encounter_id' => $id];
        ($this->api)('events', $pair + ['action' => 'check', 'device_seq' => $id])
            ->assertOk()->assertJsonPath('status', 'red_check');
        ($this->api)('events', $pair + ['action' => $result, 'device_seq' => $id + 1])
            ->assertOk()->assertJsonPath('status', $result === 'avoided' ? 'red_avoided' : 'pending');
        ($this->api)('events', $pair + ['action' => $result, 'device_seq' => $id + 2])
            ->assertOk()->assertJsonPath('outcome', 'ignored');
    }
    $scores = app(App\Services\ScoringService::class);
    expect(AchievementEvent::count())->toBe(4)
        ->and($scores->recalculate($this->run)->penalty_total)->toBe(0);
    AchievementEvent::whereStatus('pending')->update(['status' => 'accepted']);
    expect($scores->recalculate($this->run)->penalty_total)->toBe($cost);
})->with([
    ['avoided', 'avoided', 0],
    ['violation', 'avoided', 5],
    ['avoided', 'violation', 5],
    ['violation', 'violation', 10],
    ['review', 'avoided', 5],
]);

it('validates red pairs and requests review for an orphan avoidance', function () {
    $challenge = Challenge::factory()->create(['category_id' => $this->category->id]);
    ScoreObject::factory()->create([
        'challenge_id' => $challenge->id,
        'telemetry_attribute_id' => TelemetryAttribute::whereSensor('color')->whereValue('red')->firstOrFail()->id,
        'type' => 'penalty',
    ]);
    $red = ['sensor' => 'color', 'value' => 'red', 'device_seq' => 5];
    ($this->api)('events', $red + ['action' => 'avoided'])->assertUnprocessable();
    ($this->api)('events', $red + ['encounter_id' => 4])->assertUnprocessable();
    ($this->api)('events', $red + ['encounter_id' => 4, 'action' => 'avoided'])
        ->assertOk()->assertJsonPath('status', 'pending');
    expect(AchievementEvent::sole()->label)->toContain('pemeriksaan juri');
});
