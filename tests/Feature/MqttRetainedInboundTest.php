<?php

use App\Console\Commands\MqttSubscribeCommand;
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
use App\Services\Mqtt\ArenaTopics;
use App\Services\Mqtt\MqttMessageHandler;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TelemetryAttributeSeeder;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * The subscriber drops a retained inbound message: a stored `finish` or
 * `event` would be replayed on every reconnect and look like a new reading.
 * The test drives the private packet decoder directly with a socket pair, so
 * it asserts the exact wire behaviour (PUBACK, no handler call) without a
 * broker.
 */
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(TelemetryAttributeSeeder::class);

    config()->set('nanorobotic.mqtt.enabled', false);

    $this->event = Event::factory()->create(['status' => 'running']);
    $this->category = Category::factory()->create(['event_id' => $this->event->id]);
    $this->arena = Arena::factory()->create(['event_id' => $this->event->id, 'code' => 'A1']);
    $this->team = Team::factory()->create(['category_id' => $this->category->id]);
    $this->challenge = Challenge::factory()->create(['category_id' => $this->category->id]);

    ScoreObject::factory()->create([
        'challenge_id' => $this->challenge->id,
        'telemetry_attribute_id' => TelemetryAttribute::where('sensor', 'color')
            ->where('value', 'purple')->firstOrFail()->id,
    ]);

    $this->run = Run::factory()->create([
        'event_id' => $this->event->id,
        'category_id' => $this->category->id,
        'arena_id' => $this->arena->id,
        'team_id' => $this->team->id,
        'status' => RunStatus::Running,
        'started_at' => now()->subMinute(),
    ]);

    $this->command = app(MqttSubscribeCommand::class);
    $this->command->setOutput(new OutputStyle(
        new ArrayInput([]),
        new NullOutput,
    ));

    /** Build the body a PUBLISH packet carries after its fixed header. */
    $this->packet = function (string $topic, string $payload, int $packetId = 7): string {
        return pack('n', strlen($topic)).$topic.pack('n', $packetId).$payload;
    };

    /** Invoke the private decoder with a socket pair and return what it wrote. */
    $this->consume = function (string $body, int $header) {
        [$hub, $peer] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);

        $method = new ReflectionMethod(MqttSubscribeCommand::class, 'consume');
        $method->invoke($this->command, $hub, $body, $header, app(MqttMessageHandler::class));

        fclose($hub);

        stream_set_blocking($peer, false);
        $written = stream_get_contents($peer);
        fclose($peer);

        return $written;
    };
});

it('drops a retained inbound event and acknowledges it', function () {
    $body = ($this->packet)(
        ArenaTopics::inbound($this->arena, 'event'),
        json_encode(['sensor' => 'color', 'value' => 'purple', 'device_seq' => 1]),
    );

    // 0x33 = PUBLISH | QoS 1 | retain.
    $written = ($this->consume)($body, 0x33);

    // PUBACK (0x40) with the same packet id; the message itself is ignored.
    expect($written)->toBe("\x40\x02\x00\x07")
        ->and(AchievementEvent::count())->toBe(0);
});

it('processes the same event when it is not retained', function () {
    $body = ($this->packet)(
        ArenaTopics::inbound($this->arena, 'event'),
        json_encode(['sensor' => 'color', 'value' => 'purple', 'device_seq' => 1]),
    );

    // 0x32 = PUBLISH | QoS 1, retain clear.
    $written = ($this->consume)($body, 0x32);

    expect($written)->toBe("\x40\x02\x00\x07")
        ->and(AchievementEvent::count())->toBe(1)
        ->and(AchievementEvent::firstOrFail()->sensor)->toBe('color');
});

it('drops a retained inbound finish without touching the run', function () {
    $body = ($this->packet)(
        ArenaTopics::inbound($this->arena, 'finish'),
        json_encode(['run' => $this->run->uuid, 'finished_ms' => 42_000]),
    );

    ($this->consume)($body, 0x33);

    expect($this->run->fresh()->finished_ms)->toBeNull()
        ->and($this->run->fresh()->official_time_ms)->toBeNull();
});
