<?php

namespace App\Services\Achievement;

use App\Enums\AchievementStatus;
use App\Enums\RunStatus;
use App\Events\AchievementProposed;
use App\Models\AchievementEvent;
use App\Models\Run;
use App\Models\ScoreObject;
use App\Models\Team;
use App\Models\TelemetryAttribute;
use App\Models\TelemetryEvent;
use App\Services\TeamCurrentRun;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Turns one physical event published by a robot into an achievement event.
 *
 * The device only reports `sensor` + `value`; this service maps that pair to a
 * score object of the running challenge. The mapping is read from `telemetry_attributes`
 * and `score_objects`, both editable by an administrator.
 *
 * The team comes from the API key, so an event can only land on that team's
 * own run. The arena is read from the run, never from the device.
 *
 * When the pair maps to more than one object the server refuses to guess:
 * the event is stored as `unmapped` and a judge picks the target.
 */
class AchievementIngestService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{outcome:string, event?:AchievementEvent, candidates?:array<int, array<string, mixed>>, message?:string}
     */
    public function ingest(Team $team, array $payload): array
    {
        $run = $this->resolveRun($team, $payload['run'] ?? null);

        // No live run: the event is real but cannot belong to a score. Record
        // it for the audit trail and reject it. Retrying would loop forever
        // because the robot's buffer would never become valid.
        if (! $run) {
            $this->logRejected($team, $payload, 'Tidak ada run aktif untuk tim ini.');

            return ['outcome' => 'rejected', 'message' => 'Tidak ada run aktif untuk tim ini.'];
        }

        // A device replays its buffer, so the same device_seq must never create
        // a second point. Scoped to the run and the robot label: one team key
        // may be shared by two robots, each with its own sequence counter.
        $device = $this->deviceName($payload);
        $exists = AchievementEvent::where('run_id', $run->id)
            ->where('device_id', $device)
            ->where('device_seq', (int) $payload['device_seq'])
            ->exists();

        if ($exists) {
            return ['outcome' => 'ignored', 'message' => 'Kejadian ini sudah pernah diterima.'];
        }

        $sensor = (string) $payload['sensor'];
        $value = isset($payload['value']) && $payload['value'] !== '' ? (string) $payload['value'] : null;
        if (isset($payload['encounter_id'])) {
            $payload['encounter_id'] = (int) $payload['encounter_id'];
        }
        $sequence = isset($payload['seq']) ? (int) $payload['seq'] : null;

        $attribute = $this->attribute($sensor, $value);
        $candidates = $attribute ? $this->candidates($run, $attribute) : collect();

        $status = AchievementStatus::Pending;
        $object = null;
        $reason = null;

        if (! $attribute) {
            $status = AchievementStatus::Unmapped;
            $reason = 'Atribut ini belum ada di katalog aktif.';
        } elseif ($candidates->isEmpty()) {
            $status = AchievementStatus::Unmapped;
            $reason = 'Belum ada objek skor yang memakai atribut ini.';
        } elseif ($candidates->count() > 1) {
            $status = AchievementStatus::Unmapped;
            $reason = 'Lebih dari satu objek memakai atribut ini; juri memilih target.';
        } else {
            $object = $candidates->first();

            if ($object->max_quantity !== null && $sequence !== null && $sequence > (int) $object->max_quantity) {
                $status = AchievementStatus::Unmapped;
                $reason = "Urutan {$sequence} melebihi batas {$object->max_quantity} instance.";
                $object = null;
            }
        }

        try {
            $event = DB::transaction(function () use (
                $run, $team, $object, $attribute, $sensor, $value, $sequence, $payload, $status, $reason, $device
            ) {
                $label = null;
                if ($object?->type?->isPenalty() && strtolower($sensor) === 'color' && strtolower((string) $value) === 'red') {
                    // Serialize check/result pairs, including retries with a new device_seq.
                    Run::whereKey($run->id)->lockForUpdate()->firstOrFail();
                    $reds = $run->achievementEvents()->where('source', 'robot')
                        ->where('sensor', 'color')->where('value', 'red')->lockForUpdate();
                    $action = $payload['action'] ?? null;

                    if ($action === null) {
                        // Older firmware provides no maneuver evidence.
                        if (! $reds->first(['id'])) {
                            $status = AchievementStatus::RedCheck;
                        }
                    } else {
                        $id = (int) $payload['encounter_id'];
                        $prior = $reds->where('device_id', $device)
                            ->where('payload->encounter_id', $id)->get(['payload']);
                        $hasCheck = $prior->contains('payload.action', 'check');
                        $hasResult = $prior->contains(fn ($e) => $e->payload['action'] !== 'check');
                        if ($action === 'check' ? $hasCheck : $hasResult) {
                            return null;
                        }

                        $status = match ($action) {
                            'check' => AchievementStatus::RedCheck,
                            'avoided' => $hasCheck ? AchievementStatus::RedAvoided : AchievementStatus::Pending,
                            default => AchievementStatus::Pending,
                        };
                        $description = match (true) {
                            $status->isRedObservation() => $status->label(),
                            $action === 'violation' => 'Terindikasi menerobos merah',
                            default => 'Manuver belum pasti, perlu pemeriksaan juri',
                        };
                        $label = "Merah #{$id} · {$description}";
                    }
                    if ($status->isRedObservation()) {
                        $object = null;
                    }
                }

                return AchievementEvent::create([
                    'uuid' => (string) Str::uuid(),
                    'run_id' => $run->id,
                    'arena_id' => $run->arena_id,
                    'score_object_id' => $object?->id,
                    'sensor' => $sensor,
                    'value' => $value,
                    'sequence' => $sequence,
                    'device_seq' => (int) $payload['device_seq'],
                    'device_id' => $device,
                    'occurred_ms' => isset($payload['at_ms']) ? (int) $payload['at_ms'] : null,
                    'occurred_at' => isset($payload['at_ms'])
                        ? ($run->started_at ?? now())->copy()->addMilliseconds((int) $payload['at_ms'])
                        : now(),
                    'received_at' => now(),
                    'status' => $status,
                    'decided_at' => $status->isRedObservation() ? now() : null,
                    'source' => 'robot',
                    'label' => $label ?? ($status->isRedObservation() ? $status->label() : $this->label($attribute, $object, $sequence, $reason)),
                    'payload' => array_merge($payload, [
                        'mapping' => $object?->code,
                        'unmapped_reason' => $reason,
                        'team_id' => $team->id,
                    ]),
                ]);
            });
        } catch (Throwable $e) {
            // A concurrent redelivery may have inserted the same device_seq;
            // treat it as already received instead of failing the subscriber.
            if (AchievementEvent::where('run_id', $run->id)
                ->where('device_id', $device)
                ->where('device_seq', (int) $payload['device_seq'])
                ->exists()) {
                return ['outcome' => 'ignored', 'message' => 'Kejadian ini sudah pernah diterima.'];
            }

            throw $e;
        }

        if (! $event) {
            return ['outcome' => 'ignored', 'message' => 'Tahap manuver merah sudah tercatat.'];
        }

        $event->load(['scoreObject', 'run.team']);

        if ($event->status->isRedObservation()) {
            return ['outcome' => 'accepted', 'event' => $event, 'candidates' => []];
        }

        AchievementProposed::dispatch($event);

        return [
            'outcome' => 'accepted',
            'event' => $event,
            'candidates' => $candidates->map(fn (ScoreObject $o) => [
                'id' => $o->id,
                'code' => $o->code,
                'name' => $o->name,
                'points' => (int) $o->points_per_unit,
            ])->values()->all(),
        ];
    }

    private function attribute(string $sensor, ?string $value): ?TelemetryAttribute
    {
        return TelemetryAttribute::query()
            ->where('sensor', $sensor)
            ->where('is_active', true)
            ->where(function ($query) use ($value) {
                $value === null
                    ? $query->whereNull('value')
                    : $query->where('value', $value);
            })
            ->first();
    }

    /**
     * Score objects of the run's challenge that use the given attribute.
     *
     * More than one is legal (a small arena may have two checkpoint types in
     * the same colour); the caller marks the event `unmapped` instead of
     * guessing.
     *
     * @return Collection<int, ScoreObject>
     */
    private function candidates(Run $run, TelemetryAttribute $attribute): Collection
    {
        $challenge = $run->category?->challenges()->with('scoreObjects')->first();

        if (! $challenge) {
            return collect();
        }

        return $challenge->scoreObjects
            ->where('telemetry_attribute_id', $attribute->id)
            ->values();
    }

    private function label(
        ?TelemetryAttribute $attribute,
        ?ScoreObject $object,
        ?int $sequence,
        ?string $reason,
    ): string {
        $name = $object?->name ?? $attribute?->label ?? 'Kejadian';

        if ($sequence !== null) {
            $name .= " #{$sequence}";
        }

        if ($reason !== null) {
            $name .= ' · '.$reason;
        }

        return Str::limit($name, 120, '');
    }

    private function resolveRun(Team $team, mixed $uuid): ?Run
    {
        if (is_string($uuid) && $uuid !== '') {
            // A settled run must never accept a new achievement event: a
            // device replaying its buffer after the run was scored would open
            // a new vote and wedge publication. The device flushes its events
            // before sending `finish`.
            return Run::where('uuid', $uuid)
                ->where('team_id', $team->id)
                ->whereNotIn('status', [
                    RunStatus::Finished->value,
                    RunStatus::Dnf->value,
                    RunStatus::Dq->value,
                    RunStatus::NoShow->value,
                ])
                ->first();
        }

        return TeamCurrentRun::forTeam($team);
    }

    /** @param  array<string, mixed>  $payload */
    private function deviceName(array $payload): ?string
    {
        $device = $payload['device'] ?? null;

        return is_string($device) && $device !== '' ? Str::limit($device, 64, '') : null;
    }

    /** @param  array<string, mixed>  $payload */
    private function logRejected(Team $team, array $payload, string $reason): void
    {
        try {
            TelemetryEvent::create([
                'uuid' => (string) Str::uuid(),
                'run_id' => null,
                'arena_id' => null,
                'team_id' => $team->id,
                'device_id' => $this->deviceName($payload),
                'event_type' => 'achievement.rejected',
                'payload' => ['reason' => $reason, 'payload' => $payload],
                'occurred_at' => now(),
                'received_at' => now(),
            ]);
        } catch (Throwable) {
            // Supporting data only; never block the ack.
        }
    }
}
