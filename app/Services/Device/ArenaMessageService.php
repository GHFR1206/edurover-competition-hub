<?php

namespace App\Services\Device;

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\Run;
use App\Models\TelemetryEvent;
use App\Services\Achievement\AchievementIngestService;
use App\Services\ArenaCurrentRun;
use App\Services\TimingException;
use App\Services\TimingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns one HTTP request from an ESP32 into a database change.
 *
 * The arena is resolved from the API key by the middleware and passed in, so
 * a device can only ever report for its own arena -- the payload never names
 * an arena.
 *
 * Semantics are unchanged from the retired MQTT handler:
 * - all times are milliseconds since the run started (monotonic),
 * - `run` is the run UUID (optional when the arena has exactly one live run),
 * - the first reading wins and laps are upserted by `lap_no`, so a device
 *   replaying its buffer after a reconnect never rewrites an official result.
 *
 * Every method returns an "ack" document:
 * `['ok' => bool, 'outcome' => accepted|ignored|rejected|retry, ...]`.
 * The controller maps `outcome` to an HTTP status code.
 */
class ArenaMessageService
{
    public function __construct(private readonly TimingService $timing) {}

    /**
     * Which run the arena should time right now (or next up).
     *
     * Deterministic ordering lives in `ArenaCurrentRun`, shared with the
     * achievement ingest.
     */
    public function currentRun(Arena $arena): ?Run
    {
        return ArenaCurrentRun::forArena($arena);
    }

    /**
     * Snapshot of one run, in the shape the device firmware expects.
     *
     * @return array<string, mixed>
     */
    public function runPayload(Run $run): array
    {
        $run->loadMissing(['team', 'category', 'laps']);

        return [
            'id' => $run->uuid,
            'status' => $run->status->value,
            'team' => $run->team?->name,
            'category' => $run->category?->level->publicLabel(),
            'attempt_no' => $run->attempt_no,
            'started_ms' => $run->started_ms,
            'finished_ms' => $run->finished_ms,
            'official_time_ms' => $run->official_time_ms,
            'lap_count' => $run->lap_count,
            'laps' => $run->laps->map(fn ($lap) => [
                'lap_no' => $lap->lap_no,
                'lap_ms' => $lap->lap_ms,
                'cumulative_ms' => $lap->cumulative_ms,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function arenaPayload(Arena $arena): array
    {
        return [
            'id' => $arena->uuid,
            'name' => $arena->name,
            'code' => $arena->code,
        ];
    }

    /**
     * The document returned by `GET /current-run`: what to time right now.
     *
     * @return array<string, mixed>
     */
    public function currentRunMessage(Arena $arena): array
    {
        $run = $this->currentRun($arena);

        return [
            'arena' => $this->arenaPayload($arena),
            'run' => $run ? $this->runPayload($run) : null,
            'sent_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Start / laps / finish / one-shot timing.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function timing(Arena $arena, string $leaf, array $data): array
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
            return $this->ack(false, 'rejected', $validator->errors()->first(), $arena);
        }

        $validated = $validator->validated();

        if ($leaf === 'start') {
            $validated['started_ms'] ??= 0;
        }

        $requestedRun = $data['run'] ?? null;
        $run = $this->resolveRun($arena, $requestedRun);

        if ($run instanceof Run && $run->arena_id !== $arena->id) {
            // Same wording as the retired API: a device never learns whether
            // a run exists in another arena. A foreign UUID is a device bug,
            // so retrying would loop forever.
            return $this->ack(false, 'rejected', 'Tidak ada run aktif di arena ini.', $arena);
        }

        if (! $run) {
            // No live run yet: the device should keep the message buffered.
            return $this->ack(false, 'retry', 'Tidak ada run aktif di arena ini.', $arena);
        }

        // One live stopwatch per arena. A start aimed at a second run while
        // another is still running would make "current run" ambiguous, so it
        // is rejected until the operator settles the first one.
        if ($leaf === 'start' && $run->status !== RunStatus::Running) {
            $other = Run::where('arena_id', $arena->id)
                ->whereKeyNot($run->id)
                ->where('status', RunStatus::Running)
                ->exists();

            if ($other) {
                return $this->ack(
                    false,
                    'rejected',
                    'Arena ini masih menjalankan run lain. Selesaikan run tersebut lebih dulu.',
                    $arena,
                    $run,
                );
            }
        }

        // A settled run (finished/DNF/DQ/no-show) only accepts a pure replay of
        // what is already stored. New readings (a stale buffer, a device that
        // was not reset) are rejected: retrying would loop forever, and
        // accepting them would mutate an official result after it may already
        // be published.
        if ($run->status->isSettled()) {
            if ($this->isReplay($run, $validated)) {
                return $this->ack(true, 'accepted', null, $arena, $run, [
                    'first_seen' => false,
                    'laps_stored' => 0,
                    'run' => $this->runPayload($run),
                ]);
            }

            $message = $leaf === 'start'
                ? 'Run sudah selesai; sinyal start diabaikan.'
                : 'Run sudah selesai; data waktu baru ditolak.';

            return $this->ack(false, 'rejected', $message, $arena, $run);
        }

        try {
            $result = $this->timing->record($run, $arena, $validated, $this->deviceName($data));
        } catch (TimingException $e) {
            return $this->ack(false, 'rejected', $e->getMessage(), $arena, $run);
        }

        return $this->ack(true, 'accepted', null, $arena, $result['run'], [
            'first_seen' => $result['first_seen'],
            'laps_stored' => $result['laps'],
            'run' => $this->runPayload($result['run']),
        ]);
    }

    /**
     * A physical event reported by the robot (colour checkpoint, line, object
     * picked, ...). The server maps `sensor` + `value` to a score object; a
     * judge then votes on whether it really happened.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function achievementEvent(Arena $arena, array $data): array
    {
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
            return $this->ack(false, 'rejected', $validator->errors()->first(), $arena);
        }

        try {
            $result = app(AchievementIngestService::class)->ingest($arena, $validator->validated());
        } catch (Throwable $e) {
            Log::error('Achievement ingest failed', ['arena' => $arena->code, 'error' => $e->getMessage()]);

            return $this->ack(false, 'retry', 'Kejadian gagal disimpan.', $arena);
        }

        $event = $result['event'] ?? null;

        if (($result['outcome'] ?? '') === 'rejected') {
            return $this->ack(false, 'rejected', $result['message'] ?? 'Kejadian ditolak.', $arena);
        }

        return $this->ack(true, $result['outcome'] ?? 'accepted', null, $arena, $event?->run, [
            'event_id' => $event?->uuid,
            'status' => $event?->status->value,
            'label' => $event?->label,
            'candidates' => $result['candidates'] ?? [],
        ]);
    }

    /**
     * Supporting telemetry (battery, line sensor, motor current, ...). Gated
     * behind FEATURE_TELEMETRY and never contributes to official scores.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function telemetry(Arena $arena, array $data): array
    {
        if (! config('nanorobotic.telemetry_enabled')) {
            return $this->ack(true, 'ignored', 'Telemetri dinonaktifkan; pesan diabaikan.', $arena);
        }

        $validator = Validator::make($data, [
            'event' => ['nullable', 'string', 'max:64'],
            'run' => ['nullable', 'string', 'max:64'],
            'metrics' => ['nullable', 'array'],
            'occurred_ms' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            return $this->ack(false, 'rejected', $validator->errors()->first(), $arena);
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
                'occurred_at' => isset($validated['occurred_ms'])
                    ? ($run?->started_at ?? now())->copy()->addMilliseconds((int) $validated['occurred_ms'])
                    : now(),
                'received_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('Device telemetry write failed', ['arena' => $arena->code, 'error' => $e->getMessage()]);

            return $this->ack(false, 'retry', 'Telemetri gagal disimpan.', $arena);
        }

        return $this->ack(true, 'accepted', null, $arena, $run);
    }

    /**
     * True when every value in the payload is already stored on the run.
     *
     * Used to keep a replay idempotent without letting new readings touch a
     * settled run.
     *
     * @param  array<string, mixed>  $payload
     */
    private function isReplay(Run $run, array $payload): bool
    {
        if (isset($payload['started_ms']) && (int) $payload['started_ms'] !== $run->started_ms) {
            return false;
        }

        if (isset($payload['finished_ms']) && (int) $payload['finished_ms'] !== $run->finished_ms) {
            return false;
        }

        foreach ($payload['laps'] ?? [] as $lap) {
            // A lap without a number would be auto-numbered as a new lap.
            if (! isset($lap['lap_no'])) {
                return false;
            }

            $existing = $run->laps()->where('lap_no', (int) $lap['lap_no'])->first();

            if (! $existing || $existing->lap_ms !== (int) $lap['lap_ms']) {
                return false;
            }
        }

        return true;
    }

    private function resolveRun(Arena $arena, mixed $uuid): ?Run
    {
        if (is_string($uuid) && $uuid !== '') {
            return Run::where('uuid', $uuid)->first();
        }

        return $this->currentRun($arena);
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
        bool $ok,
        string $outcome,
        ?string $error,
        Arena $arena,
        ?Run $run = null,
        array $extra = [],
    ): array {
        $message = array_filter([
            'ok' => $ok,
            'outcome' => $outcome,
            'arena' => $arena->code,
            'error' => $error,
            'run_id' => $run?->uuid,
            'received_at' => Carbon::now()->toIso8601String(),
        ], fn ($value) => $value !== null);

        $message = array_merge($message, $extra);

        if (! $ok && $outcome === 'rejected') {
            Log::notice('Device message rejected', ['arena' => $arena->code, 'error' => $error]);
        }

        return $message;
    }
}
