<?php

namespace App\Services;

use App\Enums\AchievementStatus;
use App\Enums\CategoryStatus;
use App\Enums\RunStatus;
use App\Events\StandingsUpdated;
use App\Models\AchievementEvent;
use App\Models\Category;
use App\Models\CategoryPublication;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Category publication by the Chief Judge.
 *
 * Under the voting model there is no per-score approval step: a run's score is
 * computed by the server from accepted achievements. Publication is blocked
 * until every run is settled and no achievement is still waiting for a human
 * decision (pending / tied / unmapped).
 */
class PublicationService
{
    /**
     * Reasons a category cannot yet be published. Empty array = publishable.
     *
     * @return array<int, string>
     */
    public function blockingReasons(Category $category): array
    {
        $reasons = [];

        if ($category->isPublished()) {
            $reasons[] = 'Kategori sudah dipublikasikan.';
        }

        $runs = $category->runs()->with('scores')->get();

        if ($runs->isEmpty()) {
            $reasons[] = 'Belum ada run yang terjadwal pada kategori ini.';
        }

        $unfinished = $runs->filter(fn ($run) => ! $run->status->isSettled());

        if ($unfinished->isNotEmpty()) {
            $reasons[] = "Masih ada {$unfinished->count()} run yang belum selesai.";
        }

        // Time-mode categories are ranked by the arena stopwatch, so judge
        // scores are not part of the official result at all.
        if ($category->scoring_mode === 'time') {
            // Only a finished run needs a confirmed stopwatch reading. A
            // DQ/DNF/no-show is settled by its status alone and must not block
            // publication.
            $withoutTime = $runs->filter(
                fn ($run) => $run->status === RunStatus::Finished && $run->official_time_ms === null
            );

            if ($withoutTime->isNotEmpty()) {
                $reasons[] = "Ada {$withoutTime->count()} run selesai yang waktunya belum dikonfirmasi operator.";
            }

            return $reasons;
        }

        // Under the voting model a score is computed by the server and needs no
        // per-judge approval. Publication is blocked while any achievement
        // event still waits for a human decision (pending / tied / unmapped).
        $unresolved = AchievementEvent::whereIn('run_id', $runs->pluck('id'))
            ->whereIn('status', [
                AchievementStatus::Unmapped->value,
                AchievementStatus::Pending->value,
                AchievementStatus::Tied->value,
            ])
            ->count();

        if ($unresolved > 0) {
            $reasons[] = "Masih ada {$unresolved} pencapaian yang belum diputuskan.";
        }

        $runsWithoutScore = $runs->filter(
            fn ($run) => $run->status->isSettled() && $run->scores->isEmpty()
        );

        if ($runsWithoutScore->isNotEmpty()) {
            $reasons[] = "Ada {$runsWithoutScore->count()} run selesai tanpa skor.";
        }

        return $reasons;
    }

    public function canPublish(Category $category): bool
    {
        return $this->blockingReasons($category) === [];
    }

    /** @return array<int, string> the blocking reasons, empty on success */
    public function publish(Category $category, User $chief): array
    {
        $reasons = $this->blockingReasons($category);

        if ($reasons !== []) {
            return $reasons;
        }

        DB::transaction(function () use ($category, $chief) {
            $category->status = CategoryStatus::Published;
            $category->save();

            CategoryPublication::updateOrCreate(
                ['category_id' => $category->id],
                [
                    'uuid' => (string) Str::uuid(),
                    'published_at' => now(),
                    'published_by' => $chief->id,
                ],
            );

            $category->writeAudit('updated', null, ['status' => 'published'], 'Publikasi hasil kategori');
        });

        StandingsUpdated::dispatch($category->fresh(), true);

        return [];
    }
}
