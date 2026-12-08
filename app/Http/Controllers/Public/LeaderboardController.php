<?php

namespace App\Http\Controllers\Public;

use App\Enums\Level;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Event;
use App\Services\StandingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public leaderboard (Leaderboard). Shows every category's standings.
 * A row is "Resmi" only once the category is published by the Chief Judge;
 * everything else is shown as "Sementara" (provisional) and labelled so.
 */
class LeaderboardController extends Controller
{
    public function __construct(private readonly StandingsService $standings) {}

    public function __invoke(Request $request): View
    {
        $event = Event::with('categories')
            ->whereIn('status', ['running', 'scheduled', 'finished'])
            ->inDisplayOrder()
            ->latest('starts_at')
            ->first()
            ?? Event::with('categories')->latest()->first();

        $activeLevel = Level::fromAlias($request->query('level')) ?? Level::Sd;

        $category = $event?->categories->firstWhere('level', $activeLevel);

        $published = $category?->isPublished() ?? false;

        // A provisional total never reaches the public board: the standings
        // stay empty until the Chief Judge publishes the category. Coaches see
        // their own provisional score in their dashboard instead.
        $standings = ($category && $published)
            ? $this->standings->forCategory($category)
            : collect();

        return view('public.leaderboard', [
            'event' => $event,
            'activeLevel' => $activeLevel,
            'category' => $category,
            'standings' => $standings,
            'published' => $published,
            'lastUpdatedAt' => ($category && $published) ? $this->standings->lastUpdatedAt($category) : null,
            'liveEvent' => $event?->id,
            'liveCategory' => $category?->id,
            'page' => 'leaderboard',
        ]);
    }
}
