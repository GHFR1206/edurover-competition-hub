<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\CompetitionGuide;
use Illuminate\View\View;

/**
 * Public FAQ. Grouped by category; no JavaScript is required to read it.
 */
class FaqController extends Controller
{
    public function __invoke(): View
    {
        $faq = CompetitionGuide::faq();

        $grouped = collect($faq)->groupBy('category');

        return view('public.faq', [
            'faq' => $faq,
            'grouped' => $grouped,
            'categories' => $grouped->keys(),
            'page' => 'faq',
        ]);
    }
}
