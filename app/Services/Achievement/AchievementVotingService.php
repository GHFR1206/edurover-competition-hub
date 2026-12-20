<?php

namespace App\Services\Achievement;

use App\Enums\AchievementStatus;
use App\Events\AchievementDecided;
use App\Events\ScoreProvisionalUpdated;
use App\Models\AchievementEvent;
use App\Models\AchievementVote;
use App\Models\EvidenceFile;
use App\Models\ScoreObject;
use App\Models\User;
use App\Services\ScoringService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Collects judge votes on one achievement event and decides its status.
 *
 * Rules (see the design document, §4):
 * - a judge may vote at most once per event,
 * - a photo is mandatory to approve and optional to reject,
 * - the majority of the *active* judges decides immediately; the third vote
 *   after a majority no longer changes the outcome,
 * - when every active judge has voted without a majority the event is `tied`
 *   and only the Chief Judge can settle it.
 */
class AchievementVotingService
{
    public function __construct(
        private readonly ScoringService $scoring,
        private readonly AchievementIngestService $ingest,
    ) {}

    /** Number of judges currently assigned to the run's arena. */
    public function activeJudgeCount(AchievementEvent $event): int
    {
        return (int) $event->run->arena
            ->assignments()
            ->where('role', 'judge')
            ->where('is_active', true)
            ->count();
    }

    public function quorum(AchievementEvent $event): int
    {
        return intdiv($this->activeJudgeCount($event), 2) + 1;
    }

    /**
     * Record one judge's decision, then recount and recompute the run total.
     *
     * @throws ValidationException when the judge is not allowed to vote or the
     *                             evidence requirement is not met
     */
    public function vote(AchievementEvent $event, User $judge, string $decision, ?string $notes = null): AchievementVote
    {
        if (! in_array($decision, [AchievementVote::APPROVE, AchievementVote::REJECT], true)) {
            throw ValidationException::withMessages(['decision' => 'Keputusan tidak dikenal.']);
        }

        $this->assertAssigned($event, $judge);

        if (! $event->status->isOpen()) {
            throw ValidationException::withMessages([
                'decision' => 'Pencapaian ini sudah diputuskan dan tidak bisa divoting lagi.',
            ]);
        }

        // The target must be known before votes make sense; an unmapped event
        // is decided by choosing a score object first (Chief or a judge with
        // the target form).
        if ($event->score_object_id === null) {
            throw ValidationException::withMessages([
                'decision' => 'Pilih target pencapaian terlebih dahulu sebelum memberikan suara.',
            ]);
        }

        if ($decision === AchievementVote::APPROVE && ! $this->hasEvidence($event, $judge)) {
            throw ValidationException::withMessages([
                'evidence' => 'Foto bukti wajib diunggah sebelum menyetujui pencapaian.',
            ]);
        }

        $vote = DB::transaction(function () use ($event, $judge, $decision, $notes) {
            $vote = AchievementVote::updateOrCreate(
                ['achievement_event_id' => $event->id, 'judge_id' => $judge->id],
                [
                    'uuid' => (string) Str::uuid(),
                    'decision' => $decision,
                    'notes' => $notes,
                    'decided_at' => now(),
                ],
            );

            $this->recount($event);

            return $vote;
        });

        return $vote;
    }

    /** Attach (or replace) the judge's photo for this event. */
    public function attachEvidence(AchievementEvent $event, User $judge, UploadedFile $file): EvidenceFile
    {
        $this->assertAssigned($event, $judge);

        $path = $file->store('evidence/'.now()->format('Y/m'), 'local');

        return EvidenceFile::updateOrCreate(
            [
                'achievement_event_id' => $event->id,
                'uploaded_by' => $judge->id,
            ],
            [
                'uuid' => (string) Str::uuid(),
                'run_id' => $event->run_id,
                'disk' => 'local',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size_bytes' => $file->getSize(),
                'kind' => 'photo',
            ],
        );
    }

    public function hasEvidence(AchievementEvent $event, User $judge): bool
    {
        return $event->evidenceFiles()->where('uploaded_by', $judge->id)->exists();
    }

    /**
     * Recompute the event status from the current votes.
     *
     * Called after every vote and after the Chief Judge assigns a target.
     */
    public function recount(AchievementEvent $event): void
    {
        $event->refresh();
        $event->loadMissing('run.arena');

        // A targeted event with votes may already be settled; never flip an
        // accepted/rejected/overridden event because a late vote arrives.
        if (! $event->status->isOpen()) {
            return;
        }

        if ($event->score_object_id === null) {
            return;
        }

        $active = $this->activeJudgeCount($event);

        if ($active === 0) {
            return;
        }

        $approve = $event->votes()->where('decision', AchievementVote::APPROVE)->count();
        $reject = $event->votes()->where('decision', AchievementVote::REJECT)->count();
        $majority = intdiv($active, 2) + 1;

        $status = match (true) {
            $approve >= $majority => AchievementStatus::Accepted,
            $reject >= $majority => AchievementStatus::Rejected,
            ($approve + $reject) >= $active => AchievementStatus::Tied,
            default => AchievementStatus::Pending,
        };

        if ($status === $event->status) {
            return;
        }

        $event->status = $status;

        if ($status !== AchievementStatus::Pending && $status !== AchievementStatus::Tied) {
            $event->decided_at = now();
        }

        $event->save();

        AchievementDecided::dispatch($event);
        $this->recalculateRun($event);
    }

    /**
     * Chief Judge settles an unresolved event (tied, unmapped or pending).
     *
     * The reason is mandatory and kept on the event plus the audit trail.
     */
    public function decide(
        AchievementEvent $event,
        User $chief,
        string $decision,
        string $reason,
        ?ScoreObject $target = null,
    ): AchievementEvent {
        if ($event->status === AchievementStatus::RedCheck) {
            throw ValidationException::withMessages(['decision' => 'Cek merah awal tidak dinilai.']);
        }

        if (! in_array($decision, ['accepted', 'rejected'], true)) {
            throw ValidationException::withMessages(['decision' => 'Keputusan harus diterima atau ditolak.']);
        }

        if (mb_strlen(trim($reason)) < 10) {
            throw ValidationException::withMessages([
                'reason' => 'Alasan keputusan wajib diisi, minimal 10 karakter.',
            ]);
        }

        if ($event->score_object_id === null && ! $target) {
            throw ValidationException::withMessages([
                'score_object_id' => 'Tetapkan target pencapaian sebelum memutuskan.',
            ]);
        }

        return DB::transaction(function () use ($event, $chief, $decision, $reason, $target) {
            if ($target) {
                $this->assertTargetBelongsToRun($event, $target);
                $event->score_object_id = $target->id;
            }

            $event->status = $decision === 'accepted'
                ? AchievementStatus::Overridden
                : AchievementStatus::Rejected;
            $event->decided_by = $chief->id;
            $event->decided_at = now();
            $event->override_reason = $reason;
            $event->save();

            $event->writeAudit(
                'updated',
                null,
                ['status' => $event->status->value, 'score_object_id' => $event->score_object_id],
                'Keputusan Chief Judge: '.$reason,
            );

            AchievementDecided::dispatch($event);
            $this->recalculateRun($event);

            return $event->fresh(['scoreObject', 'run.team']);
        });
    }

    /**
     * Point an unmapped event at a score object (judge or Chief).
     */
    public function assignTarget(AchievementEvent $event, ScoreObject $object, User $actor): AchievementEvent
    {
        $this->assertTargetBelongsToRun($event, $object);

        if (! $event->status->isOpen()) {
            throw new RuntimeException('Pencapaian ini sudah diputuskan.');
        }

        return DB::transaction(function () use ($event, $object, $actor) {
            $event->score_object_id = $object->id;

            if ($event->status === AchievementStatus::Unmapped) {
                $event->status = AchievementStatus::Pending;
            }

            $event->save();

            $event->writeAudit(
                'updated',
                null,
                ['score_object_id' => $object->id],
                'Target pencapaian ditetapkan oleh '.$actor->name,
            );

            AchievementDecided::dispatch($event);

            return $event->fresh(['scoreObject', 'votes']);
        });
    }

    /**
     * Create a manual achievement when the sensor missed the event.
     */
    public function addManual(
        AchievementEvent $event,
        User $chief,
        string $reason,
    ): AchievementEvent {
        return DB::transaction(function () use ($event, $chief, $reason) {
            $event->source = 'manual';
            $event->decided_by = $chief->id;
            $event->decided_at = now();
            $event->override_reason = $reason;
            $event->status = AchievementStatus::Overridden;
            $event->save();

            $event->writeAudit('created', null, [
                'status' => $event->status->value,
                'score_object_id' => $event->score_object_id,
            ], 'Pencapaian manual oleh Chief Judge: '.$reason);

            $this->recalculateRun($event);

            return $event->fresh(['scoreObject', 'run.team']);
        });
    }

    private function recalculateRun(AchievementEvent $event): void
    {
        $run = $event->run()->with('category')->first();

        if (! $run) {
            return;
        }

        $score = $this->scoring->recalculate($run);

        ScoreProvisionalUpdated::dispatch($run->fresh(), $score);
    }

    private function assertAssigned(AchievementEvent $event, User $judge): void
    {
        $assigned = $judge->arenaAssignments()
            ->where('arena_id', $event->run->arena_id)
            ->where('role', 'judge')
            ->where('is_active', true)
            ->exists();

        if (! $assigned) {
            throw ValidationException::withMessages([
                'judge' => 'Anda tidak bertugas sebagai juri di arena run ini.',
            ]);
        }
    }

    private function assertTargetBelongsToRun(AchievementEvent $event, ScoreObject $object): void
    {
        $challengeIds = $event->run->category->challenges()->pluck('id');

        if (! $challengeIds->contains($object->challenge_id)) {
            throw ValidationException::withMessages([
                'score_object_id' => 'Objek skor ini bukan bagian dari challenge run tersebut.',
            ]);
        }
    }
}
