<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\CompetitionGuide;
use Illuminate\View\View;

/**
 * Public guidebook (panduan) — the competition handbook in one page: what the
 * competition is, the three levels, the flow, the rules and the scoring model.
 */
class GuidebookController extends Controller
{
    public function __invoke(): View
    {
        $event = Event::with(['categories' => fn ($q) => $q->orderBy('level')])
            ->whereIn('status', ['running', 'scheduled', 'finished'])
            ->inDisplayOrder()
            ->latest('starts_at')
            ->first()
            ?? Event::with('categories')->latest()->first();

        return view('public.guidebook', [
            'event' => $event,
            'categories' => $event?->categories ?? collect(),
            'about' => CompetitionGuide::about(),
            'levels' => CompetitionGuide::levels(),
            'steps' => CompetitionGuide::steps(),
            'rules' => CompetitionGuide::rules(),
            'logistics' => CompetitionGuide::logistics(),
            'page' => 'panduan',
        ]);
    }
}
