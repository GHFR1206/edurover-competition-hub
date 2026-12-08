<?php

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Models\AchievementEvent;
use App\Models\Arena;
use App\Models\Category;
use App\Models\Challenge;
use App\Models\Event;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\TelemetryAttribute;
use App\Models\TelemetryEvent;
use App\Services\Mqtt\ArenaTopics;
use App\Services\Mqtt\MqttMessageHandler;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TelemetryAttributeSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(TelemetryAttributeSeeder::class);

    config()->set('nanorobotic.mqtt.enabled', false);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'A1']);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);

    $this->challenge = Challenge::factory()->create(['category_id' => $this->category->id]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);

    $this->handler = app(MqttMessageHandler::class);

    $this->publish = fn (array $payload) => $this->handler->handle(
        ArenaTopics::inbound($this->arena, 'event'),
        json_encode($payload, JSON_THROW_ON_ERROR),
    );
});

/** Point a score object at an attribute from the catalog. */
function mapObject(string $sensor, ?string $value, array $attributes = []): ScoreObject
{
    $attribute = TelemetryAttribute::where('sensor', $sensor)
        ->when($value === null, fn ($q) => $q->whereNull('value'), fn ($q) => $q->where('value', $value))
        ->firstOrFail();

    return ScoreObject::factory()->create(array_merge([
        'challenge_id' => test()->challenge->id,
        'telemetry_attribute_id' => $attribute->id,
    ], $attributes));
}

/* --------------------------------------------------------------- happy path */

it('maps a robot event to a score object and opens it for voting', function () {
    $object = mapObject('color', 'purple', [
        'code' => 'SD-GRIP',
        'name' => 'Ambil objek gripper',
        'points_per_unit' => 10,
    ]);

    $ack = ($this->publish)([
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 1,
        'seq' => 1,
    ]);

    expect($ack['ok'])->toBeTrue()
        ->and($ack['outcome'])->toBe('accepted');

    $event = AchievementEvent::firstOrFail();

    expect($event->run_id)->toBe($this->run->id)
        ->and($event->score_object_id)->toBe($object->id)
        ->and($event->status)->toBe(AchievementStatus::Pending)
        ->and($event->source)->toBe('robot')
        ->and($event->sensor)->toBe('color')
        ->and($event->value)->toBe('purple')
        ->and($event->device_seq)->toBe(1);
});

it('treats a QoS 1 redelivery as already received', function () {
    mapObject('color', 'purple');

    ($this->publish)(['sensor' => 'color', 'value' => 'purple', 'device_seq' => 7]);
    $second = ($this->publish)(['sensor' => 'color', 'value' => 'purple', 'device_seq' => 7]);

    expect($second['outcome'])->toBe('ignored')
        ->and(AchievementEvent::count())->toBe(1);
});

it('accepts an empty value for a sensor without a discrete value', function () {
    mapObject('encoder', null);

    $ack = ($this->publish)(['sensor' => 'encoder', 'value' => '', 'device_seq' => 3]);

    expect($ack['outcome'])->toBe('accepted')
        ->and(AchievementEvent::firstOrFail()->value)->toBeNull();
});

/* ------------------------------------------------------------------ rejects */

it('rejects an event when the arena has no live run', function () {
    $this->run->update(['status' => RunStatus::Finished]);

    $ack = ($this->publish)(['sensor' => 'color', 'value' => 'purple', 'device_seq' => 1]);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('rejected')
        ->and(AchievementEvent::count())->toBe(0)
        ->and(TelemetryEvent::where('event_type', 'achievement.rejected')->count())->toBe(1);
});

it('rejects a payload without sensor or device_seq', function () {
    $ack = ($this->publish)(['value' => 'purple']);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('rejected');
});

/* ----------------------------------------------------------------- unmapped */

it('marks an event unmapped when the attribute is not in the catalog', function () {
    $ack = ($this->publish)(['sensor' => 'ultrasonic', 'value' => 'far', 'device_seq' => 1]);

    $event = AchievementEvent::firstOrFail();

    expect($ack['outcome'])->toBe('accepted')
        ->and($event->status)->toBe(AchievementStatus::Unmapped)
        ->and($event->score_object_id)->toBeNull();
});

it('marks an event unmapped when no score object uses the attribute', function () {
    ($this->publish)(['sensor' => 'color', 'value' => 'green', 'device_seq' => 1]);

    expect(AchievementEvent::firstOrFail()->status)->toBe(AchievementStatus::Unmapped);
});

it('marks an event unmapped when two objects share the attribute', function () {
    mapObject('color', 'blue', ['code' => 'SD-DELIVER']);
    mapObject('color', 'blue', ['code' => 'SD-PENALTY-LOST', 'type' => 'penalty']);

    $ack = ($this->publish)(['sensor' => 'color', 'value' => 'blue', 'device_seq' => 1]);

    $event = AchievementEvent::firstOrFail();

    expect($event->status)->toBe(AchievementStatus::Unmapped)
        ->and($event->score_object_id)->toBeNull()
        ->and($ack['candidates'])->toHaveCount(2);
});

it('marks an event unmapped when the sequence exceeds the object limit', function () {
    mapObject('color', 'yellow', ['code' => 'SD-COLOR', 'max_quantity' => 4]);

    ($this->publish)(['sensor' => 'color', 'value' => 'yellow', 'device_seq' => 1, 'seq' => 5]);

    $event = AchievementEvent::firstOrFail();

    expect($event->status)->toBe(AchievementStatus::Unmapped)
        ->and($event->score_object_id)->toBeNull()
        ->and($event->payload['unmapped_reason'])->toContain('melebihi batas');
});

/* ------------------------------------------------------------- topic access */

it('ignores the hub\'s own outbound topics', function () {
    $ack = $this->handler->handle(
        ArenaTopics::outbound($this->arena, 'ack'),
        json_encode(['ok' => true]),
    );

    expect($ack['outcome'])->toBe('ignored');
});

/* ------------------------------------------------------ phase 0 hardening */

it('answers retry instead of crashing when device_seq overflows the column', function () {
    mapObject('color', 'purple');

    // 2^63 is one past the signed BIGINT ceiling. It must be rejected by
    // validation (not blow up inside the database), and a temporary fault
    // must be answered `retry` so the device keeps its buffer.
    $ack = ($this->publish)([
        'sensor' => 'color',
        'value' => 'purple',
        'device_seq' => 9223372036854775808,
    ]);

    expect($ack['ok'])->toBeFalse()
        ->and($ack['outcome'])->toBe('rejected')
        ->and(AchievementEvent::count())->toBe(0);
});
