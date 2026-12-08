<?php

namespace App\Services\Mqtt;

use App\Models\Arena;
use App\Models\Run;
use App\Models\TelemetryEvent;
use App\Services\Achievement\AchievementIngestService;
use App\Services\TimingException;
use App\Services\TimingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns one message published by an ESP32 into a database change.
 *
 * Devices publish to `arena/{arena-uuid}/{start|laps|finish|timing|telemetry}`.
 * The arena comes from the topic (and was already verified by the broker's
 * ACL), never from the payload, so a device can only ever report for its own
 * arena. The payload keeps the semantics of the retired HTTP API:
 *
 * - all times are milliseconds since the run started (monotonic),
 * - `run` is the run UUID (optional when the arena has exactly one live run),
 * - the first reading wins and laps are upserted by `lap_no`, so a device
 *   replaying its buffer after a reconnect never rewrites an official result.
 *
 * Every outcome is mirrored to the outbound `arena/{uuid}/ack` topic so the
 * device knows whether to drop a buffered message or retry.
 */
class MqttMessageHandler
{
    public function __construct(private readonly TimingService $timing) {}

    /**
     * @return array<string, mixed> The ack document (also published to the device).
     */
    public function handle(string $topic, string $payload): array
    {
        $prefix = ArenaTopics::prefix();

        if (! preg_match('#^'.preg_quote($prefix, '#').'/([^/]+)/([a-z_-]+)$#', $topic, $matches)) {
            return $this->ack($topic, false, 'Topik tidak dikenali.', 'ignored');
        }

        $arena = Arena::where('uuid', $matches[1])->first();

        if (! $arena) {
            return $this->ack($topic, false, 'Arena tidak ditemukan.', 'ignored');
        }

        if (! $arena->is_active) {
            return $this->ack($topic, false, 'Arena sedang nonaktif.', 'rejected');
        }

        $leaf = $matches[2];

        // `hello` may be sent with an empty payload: the device just wants the
        // current run, so there is nothing to decode. Everything else must be
        // a JSON object.
        if ($leaf === 'hello') {
            return $this->hello($arena);
        }

        try {
            $data = json_decode($payload, true, 16, JSON_THROW_ON_ERROR);

            if (! is_array($data)) {
                throw new \JsonException('Payload harus berupa objek JSON.');
            }
        } catch (\JsonException) {
            return $this->ack($topic, false, 'Payload bukan JSON yang valid.', 'rejected', $arena);
        }

        return match ($leaf) {
            'start', 'laps', 'finish', 'timing' => $this->timing($arena, $leaf, $data),
            'event' => $this->achievementEvent($arena, $data),
            'telemetry' => $this->telemetry($arena, $data),
            // Outbound leaves (`current-run`, `ack`) must never be answered,
            // otherwise the hub would ack its own ack forever.
            default => $this->ack($topic, false, 'Topik tidak dikenali.', 'ignored'),
        };
    }

    /**
     * A physical event reported by the robot (colour checkpoint, line, object
     * picked, ...). The server maps `sensor` + `value` to a score object; a
     * judge then votes on whether it really happened.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function achievementEvent(Arena $arena, array $data): array
    {
        $topic = ArenaTopics::inbound($arena, 'event');

        $validator = Validator::make($data, [
            'sensor' => ['required', 'string', 'max:32'],
            'value' => ['nullable', 'string', 'max:32'],
            'device_seq' => ['required', 'integer', 'min:0', 'max:9223372036854775807'],
            'run' => ['nullable', 'string', 'max:64'],
            'seq' => ['nullable', 'integer', 'min:1', 'max:255'],
            'at_ms' => ['nullable', 'integer', 'min:0'],
            'device' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->ack($topic, false, $validator->errors()->first(), 'rejected', $arena);
        }

        try {
            $result = app(AchievementIngestService::class)->ingest($arena, $validator->validated());
        } catch (Throwable $e) {
            Log::error('Achievement ingest failed', ['arena' => $arena->code, 'error' => $e->getMessage()]);

            return $this->ack($topic, false, 'Kejadian gagal disimpan.', 'retry', $arena);
        }

        $event = $result['event'] ?? null;

        if (($result['outcome'] ?? '') === 'rejected') {
            return $this->ack($topic, false, $result['message'] ?? 'Kejadian ditolak.', 'rejected', $arena);
        }

        return $this->ack($topic, true, null, $result['outcome'] ?? 'accepted', $arena, $event?->run, [
            'event_id' => $event?->uuid,
            'status' => $event?->status->value,
            'label' => $event?->label,
            'candidates' => $result['candidates'] ?? [],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function timing(Arena $arena, string $leaf, array $data): array
    {
        $rules = match ($leaf) {
            'start' => ['started_ms' => ['nullable', 'integer', 'min:0']],
            'laps' => [
                'started_ms' => ['nullable', 'integer', 'min:0'],
                'laps' => ['required', 'array', 'min:1', 'max:200'],
                'laps.*.lap_no' => ['nullable', 'integer', 'min:1', 'max:200'],
                'laps.*.lap_ms' => ['required', 'integer', 'min:1'],
            ],
            'finish' => [
                'started_ms' => ['nullable', 'integer', 'min:0'],
                'finished_ms' => ['required', 'integer', 'min:1'],
                'laps' => ['nullable', 'array', 'max:200'],
                'laps.*.lap_no' => ['nullable', 'integer', 'min:1', 'max:200'],
                'laps.*.lap_ms' => ['required_with:laps', 'integer', 'min:1'],
            ],
            default => [
                'started_ms' => ['nullable', 'integer', 'min:0'],
                'finished_ms' => ['nullable', 'integer', 'min:1'],
                'laps' => ['nullable', 'array', 'max:200'],
                'laps.*.lap_no' => ['nullable', 'integer', 'min:1', 'max:200'],
                'laps.*.lap_ms' => ['required_with:laps', 'integer', 'min:1'],
            ],
        };

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            return $this->ack(ArenaTopics::inbound($arena, $leaf), false, $validator->errors()->first(), 'rejected', $arena);
        }

        $validated = $validator->validated();

        if ($leaf === 'start') {
            $validated['started_ms'] ??= 0;
        }

        $requestedRun = $data['run'] ?? null;
        $run = $this->resolveRun($arena, $requestedRun);

        if ($run instanceof Run && $run->arena_id !== $arena->id) {
            // Same wording as the retired HTTP API: a device never learns
            // whether a run exists in another arena. A foreign UUID is a
            // device bug, so retrying would loop forever.
            return $this->ack(ArenaTopics::inbound($arena, $leaf), false, 'Tidak ada run aktif di arena ini.', 'rejected', $arena);
        }

        if (! $run) {
            // No live run yet: the device should keep the message buffered.
            return $this->ack(ArenaTopics::inbound($arena, $leaf), false, 'Tidak ada run aktif di arena ini.', 'retry', $arena);
        }

        // A start that arrives after the run already finished belongs to a
        // stale buffer or a device that was not reset. Retrying would loop
        // forever, so reject it explicitly.
        if ($leaf === 'start' && $run->finished_ms !== null) {
            return $this->ack(
                ArenaTopics::inbound($arena, $leaf),
                false,
                'Run sudah selesai; sinyal start diabaikan.',
                'rejected',
                $arena,
                $run,
            );
        }

        try {
            $result = $this->timing->record($run, $arena, $validated, $this->deviceName($data));
        } catch (TimingException $e) {
            return $this->ack(ArenaTopics::inbound($arena, $leaf), false, $e->getMessage(), 'rejected', $arena, $run);
        }

        return $this->ack(ArenaTopics::inbound($arena, $leaf), true, null, 'accepted', $arena, $result['run'], [
            'first_seen' => $result['first_seen'],
            'laps_stored' => $result['laps'],
            'run' => ArenaTopics::runPayload($result['run']),
        ]);
    }

    /**
     * Supporting telemetry (battery, line sensor, motor current, ...). Gated
     * behind FEATURE_TELEMETRY and never contributes to official scores.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function telemetry(Arena $arena, array $data): array
    {
        $topic = ArenaTopics::inbound($arena, 'telemetry');

        if (! config('nanorobotic.telemetry_enabled')) {
            return $this->ack($topic, true, 'Telemetri dinonaktifkan; pesan diabaikan.', 'ignored', $arena);
        }

        $validator = Validator::make($data, [
            'event' => ['nullable', 'string', 'max:64'],
            'run' => ['nullable', 'string', 'max:64'],
            'metrics' => ['nullable', 'array'],
            'occurred_ms' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            return $this->ack($topic, false, $validator->errors()->first(), 'rejected', $arena);
        }

        $validated = $validator->validated();
        $run = $this->resolveRun($arena, $validated['run'] ?? null);

        if ($run && $run->arena_id !== $arena->id) {
            $run = null;
        }

        try {
            TelemetryEvent::create([
                'uuid' => (string) Str::uuid(),
                'run_id' => $run?->id,
                'arena_id' => $arena->id,
                'device_id' => $this->deviceName($data),
                'event_type' => 'device.'.($validated['event'] ?? 'sample'),
                'payload' => [
                    'metrics' => $validated['metrics'] ?? [],
                    'occurred_ms' => $validated['occurred_ms'] ?? null,
                ],
                'occurred_at' => $validated['occurred_ms'] ?? null
                    ? ($run?->started_at ?? now())->copy()->addMilliseconds((int) $validated['occurred_ms'])
                    : now(),
                'received_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Telemetry MQTT write failed', ['arena' => $arena->code, 'error' => $e->getMessage()]);

            return $this->ack($topic, false, 'Telemetri gagal disimpan.', 'retry', $arena);
        }

        return $this->ack($topic, true, null, 'accepted', $arena, $run);
    }

    /**
     * `hello` lets the device pull the current run right after connecting,
     * in addition to the retained `current-run` message.
     *
     * @return array<string, mixed>
     */
    private function hello(Arena $arena): array
    {
        // The retained `current-run` topic carries the same document; this
        // ack is only for devices that do not want to keep a subscription.
        return $this->ack(ArenaTopics::inbound($arena, 'hello'), true, null, 'accepted', $arena, null, [
            'current' => ArenaTopics::currentRunMessage($arena),
        ]);
    }

    private function resolveRun(Arena $arena, mixed $uuid): ?Run
    {
        if (is_string($uuid) && $uuid !== '') {
            return Run::where('uuid', $uuid)->first();
        }

        return ArenaTopics::currentRun($arena);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function deviceName(array $data): ?string
    {
        $device = $data['device'] ?? null;

        return is_string($device) && $device !== '' ? Str::limit($device, 64, '') : null;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function ack(
        string $topic,
        bool $ok,
        ?string $error,
        string $outcome,
        ?Arena $arena = null,
        ?Run $run = null,
        array $extra = [],
    ): array {
        $message = array_filter([
            'ok' => $ok,
            'outcome' => $outcome,
            'topic' => $topic,
            'error' => $error,
            'run_id' => $run?->uuid,
            'received_at' => Carbon::now()->toIso8601String(),
        ], fn ($value) => $value !== null);

        $message = array_merge($message, $extra);

        if ($arena) {
            ArenaTopics::publishQuietly(ArenaTopics::outbound($arena, 'ack'), $message, retain: false);
        }

        if (! $ok && $outcome === 'rejected') {
            Log::notice('MQTT message rejected', ['topic' => $topic, 'error' => $error]);
        }

        return $message;
    }
}
