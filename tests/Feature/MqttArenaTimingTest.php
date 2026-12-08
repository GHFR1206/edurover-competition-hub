<?php

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\ArenaDevice;
use App\Models\Category;
use App\Models\Event;
use App\Models\Run;
use App\Models\Team;
use App\Models\TelemetryEvent;
use App\Models\User;
use App\Services\Mqtt\ArenaTopics;
use App\Services\Mqtt\MqttMessageHandler;
use App\Services\StandingsService;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    config()->set('nanorobotic.mqtt.enabled', false);
    config()->set('nanorobotic.telemetry_enabled', false);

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

    $this->handler = app(MqttMessageHandler::class);

    $this->publish = fn (string $leaf, array $payload) => $this->handler->handle(
        ArenaTopics::inbound($this->arena, $leaf),
        json_encode($payload, JSON_THROW_ON_ERROR),
    );

    $this->device = ArenaDevice::create([
        'arena_id' => $this->arena->id,
        'name' => 'Perangkat A1',
        'username' => 'arena-a1',
        'password_hash' => password_hash('rahasia-perangkat', PASSWORD_BCRYPT),
        'password_prefix' => 'rahasi…',
    ]);
});

/* ------------------------------------------------------------ broker auth */

it('authenticates a valid device', function () {
    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'rahasia-perangkat'])
        ->assertOk()
        ->assertJson(['ok' => true]);

    expect($this->device->fresh()->last_auth_at)->not->toBeNull();
});

it('rejects a wrong password', function () {
    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
        ->assertForbidden()
        ->assertJson(['ok' => false]);
});

it('rejects an unknown username', function () {
    $this->postJson('/api/mqtt/auth', ['username' => 'arena-tidak-ada', 'password' => 'x'])
        ->assertForbidden();
});

it('rejects a revoked credential', function () {
    $this->device->update(['revoked_at' => now()]);

    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'rahasia-perangkat'])
        ->assertForbidden();
});

it('rejects a device whose arena is inactive', function () {
    $this->arena->update(['is_active' => false]);

    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'rahasia-perangkat'])
        ->assertForbidden();
});

it('throttles repeated failed logins for one username', function () {
    config()->set('nanorobotic.mqtt.auth_rate_limit', 3);

    foreach (range(1, 3) as $_) {
        $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
            ->assertForbidden();
    }

    // The fourth attempt is refused by the limiter before the password is
    // even checked, so brute forcing one device is bounded.
    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
        ->assertStatus(429);
});

it('keeps the throttle per username so one device cannot lock out others', function () {
    config()->set('nanorobotic.mqtt.auth_rate_limit', 2);

    // Exhaust arena-a1's budget...
    foreach (range(1, 2) as $_) {
        $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
            ->assertForbidden();
    }

    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
        ->assertStatus(429);

    // ...another device on the same broker IP still authenticates normally.
    $other = ArenaDevice::create([
        'arena_id' => $this->arena->id,
        'name' => 'Perangkat A1b',
        'username' => 'arena-a1b',
        'password_hash' => password_hash('rahasia-lain', PASSWORD_BCRYPT),
        'password_prefix' => 'rahasi…',
    ]);

    $this->postJson('/api/mqtt/auth', ['username' => $other->username, 'password' => 'rahasia-lain'])
        ->assertOk();
});

it('clears the throttle after a successful login', function () {
    config()->set('nanorobotic.mqtt.auth_rate_limit', 2);

    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
        ->assertForbidden();

    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'rahasia-perangkat'])
        ->assertOk();

    // Counter cleared, so a later typo does not immediately hit the cap.
    $this->postJson('/api/mqtt/auth', ['username' => 'arena-a1', 'password' => 'salah'])
        ->assertForbidden();
});

it('never grants broker superuser rights', function () {
    $this->postJson('/api/mqtt/superuser', ['username' => 'arena-a1'])->assertForbidden();
});

/* -------------------------------------------------------------- broker ACL */

it('allows a device to publish on its own arena topics', function () {
    foreach (ArenaTopics::INBOUND_LEAVES as $leaf) {
        $this->postJson('/api/mqtt/acl', [
            'username' => 'arena-a1',
            'topic' => "arena/{$this->arena->uuid}/{$leaf}",
            'acc' => 2,
        ])->assertOk();
    }
});

it('allows a device to publish a physical achievement event', function () {
    $this->postJson('/api/mqtt/acl', [
        'username' => 'arena-a1',
        'topic' => "arena/{$this->arena->uuid}/event",
        'acc' => 2,
    ])->assertOk();
});

it('allows a device to read its own arena subtree', function () {
    $this->postJson('/api/mqtt/acl', [
        'username' => 'arena-a1',
        'topic' => "arena/{$this->arena->uuid}/current-run",
        'acc' => 1,
    ])->assertOk();
});

it('denies publishing into another arena', function () {
    $other = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'B2']);

    $this->postJson('/api/mqtt/acl', [
        'username' => 'arena-a1',
        'topic' => "arena/{$other->uuid}/finish",
        'acc' => 2,
    ])->assertForbidden();

    $this->postJson('/api/mqtt/acl', [
        'username' => 'arena-a1',
        'topic' => "arena/{$this->arena->uuid}/hapus-semua",
        'acc' => 2,
    ])->assertForbidden();
});

it('denies reading another arena subtree', function () {
    $other = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'B2']);

    $this->postJson('/api/mqtt/acl', [
        'username' => 'arena-a1',
        'topic' => "arena/{$other->uuid}/current-run",
        'acc' => 1,
    ])->assertForbidden();
});

it('denies a revoked device at the ACL stage', function () {
    $this->device->update(['revoked_at' => now()]);

    $this->postJson('/api/mqtt/acl', [
        'username' => 'arena-a1',
        'topic' => "arena/{$this->arena->uuid}/finish",
        'acc' => 2,
    ])->assertForbidden();
});

/* ------------------------------------------------------------ timing flow */

it('records start, laps and finish from MQTT and settles the run', function () {
    $start = ($this->publish)('start', ['run' => $this->run->uuid, 'started_ms' => 0]);
    expect($start['ok'])->toBeTrue();

    $laps = ($this->publish)('laps', [
        'run' => $this->run->uuid,
        'laps' => [
            ['lap_no' => 1, 'lap_ms' => 12_000],
            ['lap_no' => 2, 'lap_ms' => 13_500],
        ],
    ]);
    expect($laps['ok'])->toBeTrue();

    $ack = ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 26_000]);

    expect($ack['ok'])->toBeTrue()
        ->and($ack['outcome'])->toBe('accepted')
        ->and($ack['run']['official_time_ms'])->toBe(26_000);

    $run = $this->run->fresh();

    expect($run->status)->toBe(RunStatus::Finished)
        ->and($run->official_time_ms)->toBe(26_000)
        ->and($run->duration_seconds)->toBe(26)
        ->and($run->timing_source)->toBe('mqtt')
        ->and($run->laps)->toHaveCount(2)
        ->and($run->laps->last()->cumulative_ms)->toBe(25_500);
});

it('accepts a one-shot timing payload', function () {
    $ack = ($this->publish)('timing', [
        'run' => $this->run->uuid,
        'started_ms' => 0,
        'finished_ms' => 41_250,
        'laps' => [['lap_ms' => 20_000], ['lap_ms' => 21_250]],
    ]);

    expect($ack['run']['official_time_ms'])->toBe(41_250)
        ->and($ack['run']['lap_count'])->toBe(2);
});

it('falls back to the arena current run when no run id is given', function () {
    $ack = ($this->publish)('start', ['started_ms' => 0]);

    expect($ack['ok'])->toBeTrue()
        ->and($ack['run_id'])->toBe($this->run->uuid);

    expect($this->run->fresh()->status)->toBe(RunStatus::Running);
});

it('is idempotent when the device replays its buffer', function () {
    ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000]);

    $replay = ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000]);

    expect($replay['ok'])->toBeTrue()
        ->and($replay['first_seen'])->toBeFalse()
        ->and($replay['run']['official_time_ms'])->toBe(30_000);

    // A conflicting later reading never overwrites the first one.
    ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 12_000]);

    expect($this->run->fresh()->official_time_ms)->toBe(30_000);
});

it('keeps lap numbers unique on retry', function () {
    $payload = ['run' => $this->run->uuid, 'laps' => [['lap_no' => 1, 'lap_ms' => 9_000]]];

    ($this->publish)('laps', $payload);
    ($this->publish)('laps', $payload);

    expect($this->run->fresh()->laps)->toHaveCount(1);
});

/* -------------------------------------------------------------- isolation */

it('never lets one arena write into another arena run', function () {
    $otherArena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'B2']);
    $otherRun = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $otherArena->id,
        'team_id' => $this->team->id,
        'attempt_no' => 2,
    ]);

    // Topic says A1, payload points at B2's run: the run must not be touched,
    // and the device is told not to retry a payload that can never succeed.
    $ack = ($this->publish)('finish', ['run' => $otherRun->uuid, 'finished_ms' => 10_000]);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('rejected')
        ->and($ack['error'])->toBe('Tidak ada run aktif di arena ini.');

    expect($otherRun->fresh()->official_time_ms)->toBeNull();
});

it('asks the device to retry when the arena has no live run', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    $ack = ($this->publish)('finish', ['finished_ms' => 10_000]);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('retry');
});

it('ignores a message for an unknown arena id', function () {
    $ack = $this->handler->handle('arena/00000000-0000-0000-0000-000000000000/finish', '{"finished_ms":1000}');

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('ignored');
});

/* ------------------------------------------------------- invalid payloads */

it('rejects an invalid timing payload', function () {
    $noFinish = ($this->publish)('finish', ['run' => $this->run->uuid]);
    expect($noFinish['ok'])->toBeFalse()->and($noFinish['outcome'])->toBe('rejected');

    $zeroFinish = ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 0]);
    expect($zeroFinish['ok'])->toBeFalse()->and($zeroFinish['outcome'])->toBe('rejected');

    $emptyLaps = ($this->publish)('laps', ['run' => $this->run->uuid, 'laps' => []]);
    expect($emptyLaps['ok'])->toBeFalse()->and($emptyLaps['outcome'])->toBe('rejected');

    $negativeLap = ($this->publish)('laps', ['run' => $this->run->uuid, 'laps' => [['lap_ms' => -5]]]);
    expect($negativeLap['ok'])->toBeFalse()->and($negativeLap['outcome'])->toBe('rejected');
});

it('rejects malformed JSON', function () {
    $ack = $this->handler->handle(ArenaTopics::inbound($this->arena, 'finish'), '{bukan json');

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('rejected')
        ->and($ack['error'])->toBe('Payload bukan JSON yang valid.');
});

it('rejects a finish that is not after the recorded start', function () {
    ($this->publish)('start', ['run' => $this->run->uuid, 'started_ms' => 5_000]);

    $ack = ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 4_000]);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['error'])->toBe('Waktu finish harus lebih besar dari waktu start.');
});

it('refuses timing for a disqualified run', function () {
    $this->run->update(['status' => RunStatus::Dq]);

    $ack = ($this->publish)('finish', ['run' => $this->run->uuid, 'finished_ms' => 30_000]);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('rejected');

    expect($this->run->fresh()->status)->toBe(RunStatus::Dq);
});

/* -------------------------------------------------------------- telemetry */

it('drops telemetry while the feature flag is off', function () {
    $ack = ($this->publish)('telemetry', ['event' => 'battery', 'metrics' => ['volt' => 7.4]]);

    expect($ack['ok'])->toBeTrue()
        ->and($ack['outcome'])->toBe('ignored');

    expect(TelemetryEvent::count())->toBe(0);
});

it('stores telemetry when the feature flag is on', function () {
    config()->set('nanorobotic.telemetry_enabled', true);

    $ack = ($this->publish)('telemetry', [
        'run' => $this->run->uuid,
        'event' => 'battery',
        'metrics' => ['volt' => 7.4, 'amp' => 1.2],
        'occurred_ms' => 5_000,
    ]);

    expect($ack['ok'])->toBeTrue()->and($ack['outcome'])->toBe('accepted');

    $event = TelemetryEvent::first();

    expect($event)->not->toBeNull()
        ->and($event->event_type)->toBe('device.battery')
        ->and($event->arena_id)->toBe($this->arena->id)
        ->and($event->run_id)->toBe($this->run->id)
        ->and($event->payload['metrics']['volt'])->toBe(7.4);
});

it('answers hello with the current run', function () {
    $ack = ($this->publish)('hello', []);

    expect($ack['ok'])->toBeTrue()
        ->and($ack['current']['run']['id'])->toBe($this->run->uuid)
        ->and($ack['current']['arena']['code'])->toBe('A1')
        ->and($ack['current']['arena']['topic'])->toBe($this->arena->uuid);
});

/* --------------------------------------------------------- topic payloads */

it('builds the current-run message with the active run', function () {
    $message = ArenaTopics::currentRunMessage($this->arena);

    expect($message['run']['id'])->toBe($this->run->uuid)
        ->and($message['run']['status'])->toBe('scheduled')
        ->and($message['arena']['code'])->toBe('A1')
        ->and($message['arena']['topic'])->toBe($this->arena->uuid);
});

it('scopes topics by arena uuid so equal codes in two events never collide', function () {
    $otherEvent = Event::factory()->create(['status' => 'running']);
    $sameCode = Arena::factory()->create(['event_id' => $otherEvent->id, 'code' => 'A1']);

    expect(ArenaTopics::inbound($sameCode, 'finish'))
        ->not->toBe(ArenaTopics::inbound($this->arena, 'finish'));

    // A payload aimed at the other event's run is refused on this topic.
    $otherTeam = Team::factory()->create(['category_id' => Category::factory()->create(['event_id' => $otherEvent->id])->id]);
    $otherRun = Run::factory()->create([
        'event_id' => $otherEvent->id,
        'category_id' => $otherTeam->category_id,
        'arena_id' => $sameCode->id,
        'team_id' => $otherTeam->id,
    ]);

    $ack = ($this->publish)('finish', ['run' => $otherRun->uuid, 'finished_ms' => 10_000]);

    expect($ack['ok'])->toBeFalse();
    expect($otherRun->fresh()->official_time_ms)->toBeNull();
});

it('returns null run when the arena has nothing scheduled', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    expect(ArenaTopics::currentRunMessage($this->arena)['run'])->toBeNull();
});

/* ------------------------------------------------- time-based standings */

it('ranks a time-mode category by the fastest official run', function () {
    $this->category->update(['scoring_mode' => 'time']);

    $slowTeam = Team::factory()->create(['category_id' => $this->category->id]);

    $slowRun = Run::factory()->create([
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
        ->and($standings->last()['team']->id)->toBe($slowTeam->id)
        ->and($standings->last()['time_ms'])->toBe(75_000);
});

/* ------------------------------------------------------ credential management */

it('lets an event admin issue and revoke a device credential', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)
        ->get(route('eventadmin.devices.index'))
        ->assertOk();

    $this->actingAs($admin)
        ->post(route('eventadmin.devices.store', $this->arena))
        ->assertRedirect(route('eventadmin.devices.index'))
        ->assertSessionHas('plain_password');

    $this->arena->refresh();
    $device = $this->arena->activeDevice;

    expect($device)->not->toBeNull()
        ->and($device->username)->toBe(session('plain_username'))
        ->and($device->verifyPassword(session('plain_password')))->toBeTrue();

    // The issued credential actually authenticates against the broker API.
    $this->postJson('/api/mqtt/auth', [
        'username' => $device->username,
        'password' => session('plain_password'),
    ])->assertOk();

    $this->actingAs($admin)
        ->delete(route('eventadmin.devices.destroy', $this->arena))
        ->assertRedirect(route('eventadmin.devices.index'));

    expect($this->arena->fresh()->active_device_id)->toBeNull()
        ->and($device->fresh()->revoked_at)->not->toBeNull();
});

it('rotating a credential invalidates the previous one', function () {
    $admin = User::factory()->create();
    $admin->assignRole('event_admin');

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->arena));
    $firstPassword = session('plain_password');
    $firstUsername = session('plain_username');

    $this->actingAs($admin)->post(route('eventadmin.devices.store', $this->arena));
    $secondPassword = session('plain_password');
    $secondUsername = session('plain_username');

    expect($secondPassword)->not->toBe($firstPassword);

    // The old username still exists but its credential is revoked.
    $this->postJson('/api/mqtt/auth', [
        'username' => $firstUsername,
        'password' => $firstPassword,
    ])->assertForbidden();

    $this->postJson('/api/mqtt/auth', [
        'username' => $secondUsername,
        'password' => $secondPassword,
    ])->assertOk();
});

it('issues a credential for an arena without a code', function () {
    // Topics use the arena UUID, so a code is optional; the username falls
    // back to the arena name.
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
        ->assertSessionHas('plain_password');

    $device = $noCode->fresh()->activeDevice;

    expect($device)->not->toBeNull()
        ->and($device->username)->toBe('arena-latihan')
        ->and(ArenaTopics::inbound($noCode->fresh(), 'finish'))
        ->toBe('arena/'.$noCode->uuid.'/finish');
});

it('blocks a non event admin from issuing credentials', function () {
    $coach = User::factory()->create();
    $coach->assignRole('coach');

    $this->actingAs($coach)
        ->post(route('eventadmin.devices.store', $this->arena))
        ->assertForbidden();
});
