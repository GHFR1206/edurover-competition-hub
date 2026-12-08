<?php

namespace App\Models;

use App\Enums\ScoreStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasUuid;
use Database\Factories\ScoreFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Score extends Model
{
    /** @use HasFactory<ScoreFactory> */
    use Auditable, HasFactory, HasUuid;

    protected $fillable = [
        'uuid', 'run_id', 'judge_id', 'version', 'status', 'source',
        'subtotal', 'penalty_total', 'total', 'override_total', 'override_reason',
        'override_by', 'override_at', 'ruleset_snapshot',
        'submitted_at', 'approved_at', 'approved_by', 'reopened_at',
        'reopened_by', 'reopen_reason', 'idempotency_key',
    ];

    protected $auditAttributes = [
        'status', 'version', 'subtotal', 'penalty_total', 'total',
        'override_total', 'override_reason', 'override_by', 'override_at',
        'submitted_at', 'approved_at', 'approved_by',
        'reopened_at', 'reopened_by', 'reopen_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => ScoreStatus::class,
            'ruleset_snapshot' => 'array',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'reopened_at' => 'datetime',
            'override_at' => 'datetime',
            'override_total' => 'integer',
        ];
    }

    /**
     * The value that counts as the official total.
     *
     * The Chief Judge's override wins when present; otherwise the computed
     * total stands. The computed value is never overwritten so the audit
     * trail keeps both numbers.
     */
    public function effectiveTotal(): int
    {
        return $this->override_total ?? (int) $this->total;
    }

    public function isOverridden(): bool
    {
        return $this->override_total !== null;
    }

    /** @return BelongsTo<Run, Score> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    /** @return BelongsTo<User, Score> */
    public function judge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'judge_id');
    }

    /** @return BelongsTo<User, Score> */
    public function overrideBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'override_by');
    }

    /** @return HasMany<ScoreLine> */
    public function lines(): HasMany
    {
        return $this->hasMany(ScoreLine::class);
    }
}
