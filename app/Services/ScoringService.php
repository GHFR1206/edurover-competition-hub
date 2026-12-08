<?php

namespace App\Services;

use App\Domain\Scoring\ScoreLineInput;
use App\Domain\Scoring\ScoringEngine;
use App\Enums\AchievementStatus;
use App\Enums\ScoreStatus;
use App\Models\AchievementEvent;
use App\Models\Run;
use App\Models\Score;
use App\Models\ScoreLine;
use App\Models\ScoreObject;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns a run's accepted achievement events into a single score row.
 *
 * Under the voting model a run has exactly one score (`judge_id = null`,
 * `source = voting`) whose quantity per object is the number of accepted
 * events for that object. The pure ScoringEngine still does the arithmetic so
 * the sign of a penalty and the `points × quantity` rule live in one place.
 */
class ScoringService
{
    public function __construct(private readonly ScoringEngine $engine = new ScoringEngine) {}

    /**
     * Recompute the score of a run from its achievement events.
     *
     * Safe to call after every vote: it is idempotent and only writes when the
     * total actually changes. A missing score row is created.
     */
    public function recalculate(Run $run): Score
    {
        return DB::transaction(function () use ($run) {
            $run->loadMissing('category');

            $objects = $this->scoreObjectsFor($run);

            // Accepted events per score object. `overridden` counts too: the
            // Chief Judge decided it happened, only the arithmetic is shared.
            $counts = $run->achievementEvents()
                ->whereIn('status', [
                    AchievementStatus::Accepted->value,
                    AchievementStatus::Overridden->value,
                ])
                ->whereNotNull('score_object_id')
                ->selectRaw('score_object_id, count(*) as total')
                ->groupBy('score_object_id')
                ->pluck('total', 'score_object_id');

            $inputs = [];
            $persisted = [];

            foreach ($objects as $object) {
                $quantity = (int) ($counts[$object->id] ?? 0);

                if ($object->max_quantity !== null) {
                    // Last-resort guard: the ingest layer already refuses an
                    // instance above the limit, but a configuration change
                    // must never make the engine throw.
                    $quantity = min($quantity, (int) $object->max_quantity);
                }

                $inputs[] = new ScoreLineInput(
                    scoreObjectId: $object->id,
                    code: $object->code,
                    pointsPerUnit: (int) $object->points_per_unit,
                    isPenalty: $object->type->isPenalty(),
                    quantity: $quantity,
                    achieved: $quantity > 0,
                    maxQuantity: $object->max_quantity,
                );

                $persisted[] = ['object' => $object, 'quantity' => $quantity];
            }

            $result = $this->engine->calculate($inputs);
            $detail = collect($result->lines)->keyBy('score_object_id');

            $score = Score::firstOrNew([
                'run_id' => $run->id,
                'version' => 1,
            ]);

            $score->fill([
                'status' => ScoreStatus::Draft,
                'source' => 'voting',
                'judge_id' => null,
            ]);

            if (! $score->exists) {
                $score->uuid = (string) Str::uuid();
            }

            $score->subtotal = $result->subtotal;
            $score->penalty_total = $result->penaltyTotal;
            $score->total = $result->total;
            $score->ruleset_snapshot = [
                'calculated_at' => now()->toIso8601String(),
                'lines' => $result->lines,
            ];

            $previous = $score->getOriginal('total');
            $score->save();

            // Replace the line snapshot so the Chief Judge can still inspect
            // how the total was reached.
            $score->lines()->delete();

            foreach ($persisted as $row) {
                if ($row['quantity'] === 0) {
                    continue;
                }

                ScoreLine::create([
                    'score_id' => $score->id,
                    'score_object_id' => $row['object']->id,
                    'quantity' => $row['quantity'],
                    'achieved' => true,
                    'points_per_unit_snapshot' => (int) $row['object']->points_per_unit,
                    'computed_points' => (int) ($detail[$row['object']->id]['computed'] ?? 0),
                ]);
            }

            if ($previous !== null && (int) $previous !== $score->total) {
                $score->writeAudit(
                    'updated',
                    ['total' => $previous],
                    ['total' => $score->total],
                    'Hitung ulang skor dari pencapaian yang diterima',
                );
            }

            return $score->fresh(['lines.scoreObject']);
        });
    }

    /**
     * Score objects of the run's challenge.
     *
     * @return Collection<int, ScoreObject>
     */
    private function scoreObjectsFor(Run $run): Collection
    {
        $challenge = $run->category->challenges()->with('scoreObjects')->first();

        return $challenge?->scoreObjects ?? collect();
    }

    /**
     * Set or clear the Chief Judge's override on a run score.
     *
     * The computed `total` is never touched: the decision is stored beside it
     * so the audit trail keeps both numbers. A reason is mandatory.
     */
    public function override(Run $run, User $chief, ?int $total, string $reason): Score
    {
        return DB::transaction(function () use ($run, $chief, $total, $reason) {
            $score = Score::firstOrNew(['run_id' => $run->id, 'version' => 1]);

            if (! $score->exists) {
                $score = $this->recalculate($run);
            }

            $score->override_total = $total;
            $score->override_reason = $reason;
            $score->override_by = $chief->id;
            $score->override_at = now();
            $score->save();

            $score->writeAudit(
                'updated',
                null,
                ['override_total' => $total, 'override_reason' => $reason],
                'Override total oleh Chief Judge',
            );

            return $score->fresh();
        });
    }

    /** Count events that still need a human decision. */
    public function unresolvedCount(Run $run): int
    {
        return AchievementEvent::where('run_id', $run->id)
            ->whereIn('status', [
                AchievementStatus::Unmapped->value,
                AchievementStatus::Pending->value,
                AchievementStatus::Tied->value,
            ])
            ->count();
    }
}
