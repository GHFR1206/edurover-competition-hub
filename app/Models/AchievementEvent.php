<?php

namespace App\Models;

use App\Enums\AchievementStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One physical event reported by a robot during a run.
 *
 * The device only says what its sensor saw (`sensor` + `value`); the server
 * maps that to a score object. Judges then vote on whether the event really
 * happened, and the outcome feeds the run total.
 */
class AchievementEvent extends Model
{
    use Auditable, HasFactory, HasUuid;

    protected $fillable = [
        'uuid', 'run_id', 'arena_id', 'score_object_id', 'sensor', 'value',
        'sequence', 'device_seq', 'device_id', 'occurred_ms', 'occurred_at',
        'received_at', 'status', 'source', 'label', 'payload', 'decided_by',
        'decided_at', 'override_reason',
    ];

    protected $auditAttributes = [
        'run_id', 'score_object_id', 'status', 'source', 'label',
        'decided_by', 'decided_at', 'override_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => AchievementStatus::class,
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'received_at' => 'datetime',
            'decided_at' => 'datetime',
            'sequence' => 'integer',
            'device_seq' => 'integer',
            'occurred_ms' => 'integer',
        ];
    }

    /** @return BelongsTo<Run, AchievementEvent> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** @return BelongsTo<Arena, AchievementEvent> */
    public function arena(): BelongsTo
    {
        return $this->belongsTo(Arena::class);
    }

    /** @return BelongsTo<ScoreObject, AchievementEvent> */
    public function scoreObject(): BelongsTo
    {
        return $this->belongsTo(ScoreObject::class);
    }

    /** @return BelongsTo<User, AchievementEvent> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return HasMany<AchievementVote> */
    public function votes(): HasMany
    {
        return $this->hasMany(AchievementVote::class);
    }

    /** @return HasMany<EvidenceFile> */
    public function evidenceFiles(): HasMany
    {
        return $this->hasMany(EvidenceFile::class);
    }

    /** True while judges still have to decide (or re-decide) this event. */
    public function isOpen(): bool
    {
        return in_array($this->status, [
            AchievementStatus::Unmapped,
            AchievementStatus::Pending,
            AchievementStatus::Tied,
        ], true);
    }

    /** True when the event adds (or subtracts) points. */
    public function isAccepted(): bool
    {
        return in_array($this->status, [
            AchievementStatus::Accepted,
            AchievementStatus::Overridden,
        ], true);
    }
}
