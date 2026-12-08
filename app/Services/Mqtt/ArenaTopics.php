<?php

namespace App\Services\Mqtt;

use App\Enums\RunStatus;
use App\Models\Arena;
use App\Models\Run;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Builds the JSON documents published on the arena's outbound topics.
 *
 * Kept separate from the publisher so the payload shape can be tested without
 * a broker, and so the ESP32 sketch and the docs share one definition.
 */
class ArenaTopics
{
    /**
     * The only leaves a device may write to.
     *
     * One source of truth: the broker ACL, the subscriber's subscription list
     * and the docs all derive from this. Adding a leaf here is enough to let a
     * device publish it *and* to make the hub listen for it -- forgetting one
     * of the two lists is how a topic silently never arrives.
     *
     * @var list<string>
     */
    public const INBOUND_LEAVES = [
        'start',
        'laps',
        'finish',
        'timing',
        'telemetry',
        'hello',
        'event',
    ];

    public static function prefix(): string
    {
        return trim((string) config('nanorobotic.mqtt.topic_prefix', 'arena'), '/');
    }

    /**
     * The topic segment that identifies one arena.
     *
     * Uses the arena UUID, not its `code`: codes are only unique per event,
     * so two events running `ARENA-1` would share a topic and timing could
     * land in the wrong event.
     */
    public static function key(Arena $arena): string
    {
        return (string) $arena->uuid;
    }

    /** The topic an arena may publish on, e.g. `arena/{uuid}/finish`. */
    public static function inbound(Arena $arena, string $leaf): string
    {
        return self::prefix().'/'.self::key($arena).'/'.$leaf;
    }

    /** The topic the hub publishes on, e.g. `arena/{uuid}/current-run`. */
    public static function outbound(Arena $arena, string $leaf): string
    {
        return self::inbound($arena, $leaf);
    }

    /** Which run the arena should time right now (or next up). */
    public static function currentRun(Arena $arena): ?Run
    {
        return Run::with(['team', 'category', 'laps'])
            ->where('arena_id', $arena->id)
            ->whereIn('status', [
                RunStatus::Running->value,
                RunStatus::Called->value,
                RunStatus::Ready->value,
                RunStatus::Scheduled->value,
            ])
            ->orderByRaw(
                'case when status in (?, ?, ?) then 0 else 1 end',
                [RunStatus::Running->value, RunStatus::Called->value, RunStatus::Ready->value],
            )
            ->orderBy('scheduled_at')
            ->first();
    }

    /**
     * Snapshot of one run, in the same shape the old HTTP API returned so
     * existing device logic and the operator page keep working.
     *
     * @return array<string, mixed>
     */
    public static function runPayload(Run $run): array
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
    public static function arenaPayload(Arena $arena): array
    {
        return [
            'id' => $arena->uuid,
            'name' => $arena->name,
            'code' => $arena->code,
            // The exact segment a device must use in its topics.
            'topic' => self::key($arena),
        ];
    }

    /**
     * Retained message: a device that reconnects immediately learns what to
     * time, even if it missed the live event.
     *
     * @return array<string, mixed>
     */
    public static function currentRunMessage(Arena $arena): array
    {
        $run = self::currentRun($arena);

        return [
            'arena' => self::arenaPayload($arena),
            'run' => $run ? self::runPayload($run) : null,
            'sent_at' => now()->toIso8601String(),
        ];
    }

    /** Best-effort publish helper: a broker hiccup must never break a request. */
    public static function publishQuietly(string $topic, array $message, bool $retain = true): void
    {
        if (! config('nanorobotic.mqtt.enabled')) {
            return;
        }

        try {
            app(MqttPublisher::class)->publish($topic, $message, $retain);
        } catch (Throwable $e) {
            Log::warning('MQTT publish failed', ['topic' => $topic, 'error' => $e->getMessage()]);
        }
    }
}
