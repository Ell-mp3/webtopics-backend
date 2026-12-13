<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\Request;

class PlaceController extends Controller
{
    public function geojson(Request $request)
    {
        $posts = Post::published()
            ->whereNotNull('place_id')
            ->with(['category', 'place'])
            ->when($request->query('category'), fn ($q, $slug) => $q->whereRelation('category', 'slug', $slug))
            ->latest('published_at')
            ->get();

        $features = $posts->map(fn (Post $post) => [
            'type' => 'Feature',
            'id' => $post->id,
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [$post->place->lng, $post->place->lat],
            ],
            'properties' => [
                'title' => $post->title,
                'slug' => $post->slug,
                'summary' => $post->summary,
                'url' => $post->frontendUrl(),
                'published_at' => $post->published_at->toIso8601String(),
                'category' => $post->category->slug,
                'place' => $post->place->name,
                'wikidata_id' => $post->place->wikidata_id,
            ],
        ]);

        return response()
            ->json(['type' => 'FeatureCollection', 'features' => $features->values()])
            ->header('Content-Type', 'application/geo+json');
    }
}
