<?php

namespace App\Models;

use App\Enums\RunStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasUuid;
use Database\Factories\RunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Run extends Model
{
    /** @use HasFactory<RunFactory> */
    use Auditable, HasFactory, HasUuid, SoftDeletes;

    protected $fillable = [
        'uuid', 'event_id', 'category_id', 'arena_id', 'team_id', 'heat_slot_id',
        'attempt_no', 'status', 'scheduled_at', 'called_at', 'started_at',
        'finished_at', 'duration_seconds', 'notes', 'outcome_reason', 'operator_id',
        'started_ms', 'finished_ms', 'official_time_ms', 'lap_count',
        'timing_recorded_at', 'timing_source', 'timing_confirmed_at', 'timing_confirmed_by',
    ];

    protected $auditAttributes = [
        'status', 'attempt_no', 'started_at', 'finished_at',
        'duration_seconds', 'outcome_reason', 'operator_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'scheduled_at' => 'datetime',
            'called_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'timing_recorded_at' => 'datetime',
            'timing_confirmed_at' => 'datetime',
            'started_ms' => 'integer',
            'finished_ms' => 'integer',
            'official_time_ms' => 'integer',
            'lap_count' => 'integer',
        ];
    }

    public static function createNextAttempt(array $attributes): self
    {
        return DB::transaction(function () use ($attributes) {
            Team::whereKey($attributes['team_id'])->lockForUpdate()->firstOrFail();
            $last = static::withTrashed()->where('team_id', $attributes['team_id'])
                ->where('category_id', $attributes['category_id'])
                ->orderByDesc('attempt_no')->lockForUpdate()->value('attempt_no');

            $attributes['attempt_no'] = ((int) $last) + 1;

            return static::create($attributes);
        }, 3);
    }

    /** @return BelongsTo<Event, Run> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Category, Run> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<Arena, Run> */
    public function arena(): BelongsTo
    {
        return $this->belongsTo(Arena::class);
    }

    /** @return BelongsTo<Team, Run> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<HeatSlot, Run> */
    public function heatSlot(): BelongsTo
    {
        return $this->belongsTo(HeatSlot::class);
    }

    /** @return BelongsTo<User, Run> */
    public function timingConfirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'timing_confirmed_by');
    }

    /**
     * A finished run whose official time still waits for a human.
     *
     * The robot may have sent `finish`, but a team holds its own key, so the
     * reading is not official until an operator accepts it. The robot may also
     * have failed entirely; then the operator types the stopwatch value from
     * the arena. Standings and publication only look at `official_time_ms`.
     */
    public function needsTimingConfirmation(): bool
    {
        return $this->status === RunStatus::Finished
            && $this->official_time_ms === null;
    }

    /** @return HasMany<Score> */
    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    /** @return HasMany<RunLap> */
    public function laps(): HasMany
    {
        return $this->hasMany(RunLap::class)->orderBy('lap_no');
    }

    /** @return HasMany<EvidenceFile> */
    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    /** @return HasMany<AchievementEvent> */
    public function achievementEvents(): HasMany
    {
        return $this->hasMany(AchievementEvent::class);
    }
}
