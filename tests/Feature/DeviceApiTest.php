<?php

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Arena;
use App\Models\ArenaDevice;
use App\Models\Category;
use App\Models\Challenge;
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
 * HTTP transport for arena devices.
 *
 * The device authenticates with a bearer API key; the arena comes from that
 * key, never from the payload. Responses keep the old MQTT `ack` shape and
 * map to HTTP status codes: accepted/ignored 200, rejected 422, retry 409.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(TelemetryAttributeSeeder::class);

    config()->set('nanorobotic.telemetry_enabled', false);
    config()->set('nanorobotic.device_rate_limit', 120);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'A1']);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Scheduled,
    ]);

    $this->key = ArenaDevice::generateKey();

    $this->device = ArenaDevice::create([
        'arena_id' => $this->arena->id,
        'name' => 'Perangkat A1',
        'username' => 'arena-a1',
        'api_key_hash' => ArenaDevice::hashKey($this->key),
        'api_key_prefix' => ArenaDevice::prefixFor($this->key),
    ]);

    $this->api = fn (string $path, array $payload = []) => $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->postJson("/api/v1/arena/{$path}", $payload);
});

/* ------------------------------------------------------------ authentication */

it('accepts a valid API key and touches last_seen_at', function () {
    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/arena/current-run')
        ->assertOk()
        ->assertJson(['ok' => true, 'outcome' => 'accepted']);

    expect($this->device->fresh()->last_seen_at)->not->toBeNull();
});

it('rejects a missing API key', function () {
    $this->getJson('/api/v1/arena/current-run')
        ->assertStatus(401)
        ->assertJson(['ok' => false]);
});

it('rejects an unknown API key', function () {
    $this->withHeader('Authorization', 'Bearer nrb_tidak-ada')
        ->getJson('/api/v1/arena/current-run')
        ->assertStatus(401);
});

it('rejects a revoked key', function () {
    $this->device->update(['revoked_at' => now()]);

    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/arena/current-run')
        ->assertStatus(401);
});

it('rejects a device whose arena is inactive', function () {
    $this->arena->update(['is_active' => false]);

    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/arena/current-run')
        ->assertStatus(403);
});

/* --------------------------------------------------------------- current run */

it('returns the current run with laps', function () {
    $response = $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/arena/current-run')
        ->assertOk();

    expect($response->json('run.id'))->toBe($this->run->uuid)
        ->and($response->json('run.status'))->toBe('scheduled')
        ->and($response->json('arena.code'))->toBe('A1');
});

it('returns a null run when the arena has nothing scheduled', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    $this->withHeader('Authorization', 'Bearer '.$this->key)
        ->getJson('/api/v1/arena/current-run')
        ->assertOk()
        ->assertJsonPath('run', null);
});

/* ------------------------------------------------------------- timing flow */

it('records start, laps and finish and settles the run', function () {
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

    expect($response->json('outcome'))->toBe('accepted')
        ->and($response->json('run.official_time_ms'))->toBe(26_000);

    $run = $this->run->fresh();

    expect($run->status)->toBe(RunStatus::Finished)
        ->and($run->official_time_ms)->toBe(26_000)
        ->and($run->duration_seconds)->toBe(26)
        ->and($run->timing_source)->toBe('api')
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

    expect($response->json('run.official_time_ms'))->toBe(41_250)
        ->and($response->json('run.lap_count'))->toBe(2);
});

it('falls back to the arena current run when no run id is given', function () {
    $response = ($this->api)('start', ['started_ms' => 0])->assertOk();

    expect($response->json('run_id'))->toBe($this->run->uuid);
    expect($this->run->fresh()->status)->toBe(RunStatus::Running);
});

it('is idempotent when the device replays its buffer', function () {
    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000])->assertOk();

    $replay = ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000])
        ->assertOk();

    expect($replay->json('first_seen'))->toBeFalse()
        ->and($replay->json('run.official_time_ms'))->toBe(30_000);

    // A conflicting later reading never overwrites the first one.
    ($this->api)('finish', ['run' => $this->run->uuid, 'finished_ms' => 12_000])
        ->assertStatus(422);

    expect($this->run->fresh()->official_time_ms)->toBe(30_000);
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

/* ---------------------------------------------------------------- isolation */

it('never lets one arena write into another arena run', function () {
    $otherArena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'B2']);
    $otherRun = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $otherArena->id,
        'team_id' => $this->team->id,
        'attempt_no' => 2,
    ]);

    ($this->api)('finish', ['run' => $otherRun->uuid, 'finished_ms' => 10_000])
        ->assertStatus(422)
        ->assertJson([
            'outcome' => 'rejected',
            'error' => 'Tidak ada run aktif di arena ini.',
        ]);

    expect($otherRun->fresh()->official_time_ms)->toBeNull();
});

it('asks the device to retry when the arena has no live run', function () {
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
    $this->call('POST', '/api/v1/arena/finish', [], [], [], [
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
        ->and($event->arena_id)->toBe($this->arena->id)
        ->and($event->run_id)->toBe($this->run->id)
        ->and($event->payload['metrics']['volt'])->toBe(7.4);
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

it('rejects an event when the arena has no live run', function () {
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
    $otherKey = ArenaDevice::generateKey();
    ArenaDevice::create([
        'arena_id' => $this->arena->id,
        'name' => 'Perangkat A1b',
        'username' => 'arena-a1b',
        'api_key_hash' => ArenaDevice::hashKey($otherKey),
        'api_key_prefix' => ArenaDevice::prefixFor($otherKey),
    ]);

    $this->withHeader('Authorization', 'Bearer '.$otherKey)
        ->postJson('/api/v1/arena/start', ['started_ms' => 0])
        ->assertOk();
});

/* ------------------------------------------------------ credential management */

it('lets an event admin issue and revoke a device key', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)
        ->get(route('eventadmin.devices.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store', $this->arena))
        ->assertRedirect(route('eventadmin.devices.index'))
        ->assertSessionHas('plain_key');

    $this->arena->refresh();
    $device = $this->arena->activeDevice;
    $key = session('plain_key');

    expect($device)->not->toBeNull()
        ->and($device->username)->toBe(session('plain_username'))
        ->and($device->verifyApiKey($key))->toBeTrue()
        ->and($device->api_key_hash)->toBe(hash('sha256', $key));

    // The issued key actually authenticates against the device API.
    $this->withHeader('Authorization', 'Bearer '.$key)
        ->getJson('/api/v1/arena/current-run')
        ->assertOk();

    $this->actingAs($admin)
        ->delete(route('eventadmin.devices.destroy', $this->arena))
        ->assertRedirect(route('eventadmin.devices.index'));

    expect($this->arena->fresh()->active_device_id)->toBeNull()
        ->and($device->fresh()->revoked_at)->not->toBeNull();
});

it('rotating a key invalidates the previous one', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->arena));
    $firstKey = session('plain_key');

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->arena));
    $secondKey = session('plain_key');

    expect($secondKey)->not->toBe($firstKey);

    $this->withHeader('Authorization', 'Bearer '.$firstKey)
        ->getJson('/api/v1/arena/current-run')
        ->assertStatus(401);

    $this->withHeader('Authorization', 'Bearer '.$secondKey)
        ->getJson('/api/v1/arena/current-run')
        ->assertOk();
});

it('issues a key for an arena without a code', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $noCode = Arena::factory()->create([
        'event_id' => $this->event->id,
        'code' => null,
        'name' => 'Arena Latihan',
    ]);

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store', $noCode))
        ->assertRedirect(route('eventadmin.devices.index'))
        ->assertSessionHas('plain_key');

    $device = $noCode->fresh()->activeDevice;

    expect($device)->not->toBeNull()
        ->and($device->username)->toBe('arena-latihan')
        ->and($device->verifyApiKey(session('plain_key')))->toBeTrue();
});

it('blocks a non event admin from issuing keys', function () {
    $coach = User::factory()->create();
    $coach->assignRole('coach');

    $this->actingAs($coach)
        ->post(route('eventadmin.devices.store', $this->arena))
        ->assertForbidden();
});

/* ------------------------------------------------------- time-based standings */

it('ranks a time-mode category by the fastest official run', function () {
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

    expect($this->run->fresh()->status)->toBe(RunStatus::Scheduled)
        ->and($otherRun->fresh()->status)->toBe(RunStatus::Running);
});
