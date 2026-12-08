<?php

namespace App\Http\Controllers\Chief;

use App\Enums\AchievementStatus;
use App\Enums\CategoryStatus;
use App\Http\Controllers\Controller;
use App\Models\AchievementEvent;
use App\Models\Category;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Chief Judge landing page.
 *
 * Under the voting model there is no per-score approval step: the server
 * computes one score per run from accepted achievements, and the Chief only
 * settles what the judges could not (tied / unmapped events), overrides a
 * total with a reason, and publishes a category.
 */
class DashboardController extends Controller
{
    public function dashboard(Request $request): View
    {
        $event = $this->activeEvent();

        $scope = fn ($query) => $query->when(
            $event,
            fn ($q) => $q->whereHas('run', fn ($r) => $r->where('event_id', $event->id)),
        );

        $open = $scope(AchievementEvent::query())
            ->whereIn('status', [
                AchievementStatus::Unmapped->value,
                AchievementStatus::Pending->value,
                AchievementStatus::Tied->value,
            ])
            ->count();

        $tied = $scope(AchievementEvent::query())
            ->where('status', AchievementStatus::Tied->value)
            ->count();

        $published = Category::query()
            ->when($event, fn ($q) => $q->where('event_id', $event->id))
            ->where('status', CategoryStatus::Published->value)
            ->count();

        return view('chief.dashboard', [
            'open' => $open,
            'tied' => $tied,
            'published' => $published,
            'page' => 'review',
        ]);
    }

    private function activeEvent(): ?Event
    {
        return Event::whereIn('status', ['running', 'scheduled', 'finished'])
            ->inDisplayOrder()
            ->latest('starts_at')
            ->first()
            ?? Event::latest('starts_at')->first();
    }
}
