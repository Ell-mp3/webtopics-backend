<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FeedSource;
use App\Services\FeedReader;
use Illuminate\Http\Request;

class ReaderController extends Controller
{
    private const PER_PAGE = 20;

    public function index(Request $request, FeedReader $reader)
    {
        $sources = FeedSource::orderBy('title')->get();
        $result = $reader->merged($sources);

        $all = $result['items'];
        $counts = $all->countBy('source_id');

        $sourceId = $request->integer('source');
        $filtered = $sourceId > 0
            ? $all->where('source_id', $sourceId)->values()
            : $all;

        $total = $filtered->count();
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, $request->integer('page', 1)), $lastPage);

        return [
            'sources' => $sources->map(fn (FeedSource $source) => [
                ...$source->only(['id', 'title', 'url', 'site_url']),
                'count' => $counts->get($source->id, 0),
            ])->values(),
            'items' => $filtered->forPage($page, self::PER_PAGE)->values(),
            'errors' => $result['errors'],
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => self::PER_PAGE,
                'total' => $total,
                'total_all' => $all->count(),
            ],
        ];
    }
}
