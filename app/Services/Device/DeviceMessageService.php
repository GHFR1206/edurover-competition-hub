<?php

namespace App\Services\Device;

use App\Enums\RunStatus;
use App\Models\Run;
use App\Models\Team;
use App\Models\TelemetryEvent;
use App\Services\Achievement\AchievementIngestService;
use App\Services\TeamCurrentRun;
use App\Services\TimingException;
use App\Services\TimingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns one HTTP request from a team's ESP32 into a database change.
 *
 * The team is resolved from the API key by the middleware and passed in, so a
 * robot can only ever report for its own team -- the payload never names a
 * team or an arena.
 *
 * Semantics are unchanged from the retired MQTT handler:
 * - all times are milliseconds since the run started (monotonic),
 * - `run` is the run UUID (optional when the team has exactly one live run),
 * - the first reading wins and laps are upserted by `lap_no`, so a device
 *   replaying its buffer after a reconnect never rewrites an official result.
 *
 * A reading is not an official time: `TimingService` stores it, but
 * `official_time_ms` stays null until an operator confirms it (a team holds
 * its own key, so the robot alone cannot be the final authority).
 *
 * Every method returns an "ack" document:
 * `['ok' => bool, 'outcome' => accepted|ignored|rejected|retry, ...]`.
 * The controller maps `outcome` to an HTTP status code.
 */
class DeviceMessageService
{
    public function __construct(private readonly TimingService $timing) {}

    /**
     * Which run the team should time right now (or next up).
     *
     * Deterministic ordering lives in `TeamCurrentRun`, shared with the
     * achievement ingest.
     */
    public function currentRun(Team $team): ?Run
    {
        return TeamCurrentRun::forTeam($team);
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
            'arena' => $run->arena?->code,
            'attempt_no' => $run->attempt_no,
            'started_ms' => $run->started_ms,
            'finished_ms' => $run->finished_ms,
            'official_time_ms' => $run->official_time_ms,
            'timing_confirmed' => $run->timing_confirmed_at !== null,
            'lap_count' => $run->lap_count,
            'laps' => $run->laps->map(fn ($lap) => [
                'lap_no' => $lap->lap_no,
                'lap_ms' => $lap->lap_ms,
                'cumulative_ms' => $lap->cumulative_ms,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function teamPayload(Team $team): array
    {
        return [
            'id' => $team->uuid,
            'name' => $team->name,
            'short_name' => $team->short_name,
            'category' => $team->category?->level->publicLabel(),
        ];
    }

    /**
     * The document returned by `GET /current-run`: what to time right now.
     *
     * @return array<string, mixed>
     */
    public function currentRunMessage(Team $team): array
    {
        $run = $this->currentRun($team);

        return [
            'team' => $this->teamPayload($team),
            'run' => $run ? $this->runPayload($run) : null,
            'accepts_start' => $run !== null && TeamCurrentRun::acceptsStart($run),
            'sent_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Start / laps / finish / one-shot timing.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function timing(Team $team, string $leaf, array $data): array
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

        $rules['run'] = ['sometimes', 'required', 'uuid'];
        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            return $this->ack(false, 'rejected', $validator->errors()->first(), $team);
        }

        $validated = $validator->validated();

        if ($leaf === 'start') {
            $validated['started_ms'] ??= 0;
        }

        $requestedRun = $data['run'] ?? null;
        $run = $this->resolveRun($team, $requestedRun);

        if ($run instanceof Run && $run->team_id !== $team->id) {
            // A device never learns whether a run exists for another team. A
            // foreign UUID is a device bug, so retrying would loop forever.
            return $this->ack(false, 'rejected', 'Tidak ada run aktif untuk tim ini.', $team);
        }

        if (! $run) {
            // No live run yet: the device should keep the message buffered.
            return $this->ack(false, 'retry', 'Tidak ada run aktif untuk tim ini.', $team);
        }

        // A settled run (finished/DNF/DQ/no-show) only accepts a pure replay of
        // what is already stored. New readings (a stale buffer, a device that
        // was not reset) are rejected: retrying would loop forever, and
        // accepting them would mutate an official result after it may already
        // be published. Checked before the start gate so a stale start is not
        // buffered forever by a finished run.
        if ($run->status->isSettled()) {
            if ($this->isReplay($run, $validated)) {
                return $this->ack(true, 'accepted', null, $team, $run, [
                    'first_seen' => false,
                    'laps_stored' => 0,
                    'run' => $this->runPayload($run),
                ]);
            }

            $message = $leaf === 'start'
                ? 'Run sudah selesai; sinyal start diabaikan.'
                : 'Run sudah selesai; data waktu baru ditolak.';

            return $this->ack(false, 'rejected', $message, $team, $run);
        }

        // A start only counts once the operator has called the team and marked
        // the run ready. A robot that starts a `scheduled` run would begin the
        // stopwatch before the arena is free, so the message stays buffered.
        if ($leaf === 'start' && ! TeamCurrentRun::acceptsStart($run)) {
            return $this->ack(
                false,
                'retry',
                'Run belum dipanggil operator; sinyal start disimpan dan diulang.',
                $team,
                $run,
            );
        }

        // One live stopwatch per arena. A start aimed at a second run while
        // another is still running would make the arena ambiguous, so it is
        // rejected until the operator settles the first one.
        if ($leaf === 'start' && $run->status !== RunStatus::Running) {
            $other = Run::where('arena_id', $run->arena_id)
                ->whereKeyNot($run->id)
                ->where('status', RunStatus::Running)
                ->exists();

            if ($other) {
                return $this->ack(
                    false,
                    'rejected',
                    'Arena ini masih menjalankan run lain. Selesaikan run tersebut lebih dulu.',
                    $team,
                    $run,
                );
            }
        }

        try {
            $result = $this->timing->record($run, $validated, $this->deviceName($data));
        } catch (TimingException $e) {
            return $this->ack(false, 'rejected', $e->getMessage(), $team, $run);
        }

        return $this->ack(true, 'accepted', null, $team, $result['run'], [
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
    public function achievementEvent(Team $team, array $data): array
    {
        $validator = Validator::make($data, [
            'action' => ['required_with:encounter_id', 'string', 'in:check,avoided,violation,review'],
            'encounter_id' => ['required_with:action', 'integer', 'min:1', 'max:4294967295'],
            'sensor' => ['required', 'string', 'max:32'],
            'value' => ['nullable', 'string', 'max:32'],
            'device_seq' => ['required', 'integer', 'min:0', 'max:9223372036854775807'],
            'run' => ['sometimes', 'required', 'uuid'],
            'seq' => ['nullable', 'integer', 'min:1', 'max:255'],
            'at_ms' => ['nullable', 'integer', 'min:0'],
            'device' => ['nullable', 'string', 'max:64'],
        ]);

        if ($validator->fails()) {
            return $this->ack(false, 'rejected', $validator->errors()->first(), $team);
        }

        if (isset($data['action']) && ($data['sensor'] !== 'color' || ($data['value'] ?? null) !== 'red')) {
            return $this->ack(false, 'rejected', 'Aksi merah hanya untuk sensor color/red.', $team);
        }

        try {
            $result = app(AchievementIngestService::class)->ingest($team, $validator->validated());
        } catch (Throwable $e) {
            Log::error('Achievement ingest failed', ['team' => $team->id, 'error' => $e->getMessage()]);

            return $this->ack(false, 'retry', 'Kejadian gagal disimpan.', $team);
        }

        $event = $result['event'] ?? null;

        if (($result['outcome'] ?? '') === 'rejected') {
            return $this->ack(false, 'rejected', $result['message'] ?? 'Kejadian ditolak.', $team);
        }

        return $this->ack(true, $result['outcome'] ?? 'accepted', null, $team, $event?->run, [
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
    public function telemetry(Team $team, array $data): array
    {
        if (! config('nanorobotic.telemetry_enabled')) {
            return $this->ack(true, 'ignored', 'Telemetri dinonaktifkan; pesan diabaikan.', $team);
        }

        $validator = Validator::make($data, [
            'event' => ['nullable', 'string', 'max:64'],
            'run' => ['sometimes', 'required', 'uuid'],
            'metrics' => ['nullable', 'array'],
            'occurred_ms' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($validator->fails()) {
            return $this->ack(false, 'rejected', $validator->errors()->first(), $team);
        }

        $validated = $validator->validated();
        $run = $this->resolveRun($team, $validated['run'] ?? null);

        if (isset($validated['run']) && (! $run || $run->team_id !== $team->id)) {
            return $this->ack(false, 'rejected', 'Run tidak tersedia untuk tim ini.', $team);
        }

        try {
            TelemetryEvent::create([
                'uuid' => (string) Str::uuid(),
                'run_id' => $run?->id,
                'arena_id' => $run?->arena_id,
                'team_id' => $team->id,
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
            Log::warning('Device telemetry write failed', ['team' => $team->id, 'error' => $e->getMessage()]);

            return $this->ack(false, 'retry', 'Telemetri gagal disimpan.', $team);
        }

        return $this->ack(true, 'accepted', null, $team, $run);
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

    private function resolveRun(Team $team, mixed $uuid): ?Run
    {
        if (is_string($uuid) && $uuid !== '') {
            return Run::where('uuid', $uuid)->first();
        }

        return $this->currentRun($team);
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
        Team $team,
        ?Run $run = null,
        array $extra = [],
    ): array {
        $message = array_filter([
            'ok' => $ok,
            'outcome' => $outcome,
            'team' => $team->short_name ?? $team->name,
            'error' => $error,
            'run_id' => $run?->uuid,
            'received_at' => Carbon::now()->toIso8601String(),
        ], fn ($value) => $value !== null);

        $message = array_merge($message, $extra);

        if (! $ok && $outcome === 'rejected') {
            Log::notice('Device message rejected', ['team' => $team->id, 'error' => $error]);
        }

        return $message;
    }
}
