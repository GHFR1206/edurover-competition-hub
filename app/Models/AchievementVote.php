<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One judge's decision on one achievement event.
 *
 * A judge may vote at most once per event (enforced by a unique index); the
 * panel majority decides the event, and the Chief Judge breaks a tie.
 */
class AchievementVote extends Model
{
    use Auditable, HasFactory, HasUuid;

    public const APPROVE = 'approve';

    public const REJECT = 'reject';

    protected $fillable = [
        'uuid', 'achievement_event_id', 'judge_id', 'decision', 'notes', 'decided_at',
    ];

    protected $auditAttributes = ['achievement_event_id', 'judge_id', 'decision', 'notes'];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AchievementEvent, AchievementVote> */
    public function achievementEvent(): BelongsTo
    {
        return $this->belongsTo(AchievementEvent::class);
    }

    /** @return BelongsTo<User, AchievementVote> */
    public function judge(): BelongsTo
    {
        return $this->belongsTo(User::class, 'judge_id');
    }

    public function isApproval(): bool
    {
        return $this->decision === self::APPROVE;
    }
}
