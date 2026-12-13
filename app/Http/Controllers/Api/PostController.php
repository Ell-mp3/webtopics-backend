<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PostResource;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index(Request $request)
    {
        $posts = Post::published()
            ->with(['category', 'place'])
            ->when($request->query('category'), fn ($q, $slug) => $q->whereRelation('category', 'slug', $slug))
            ->latest('published_at')
            ->paginate(10);

        return PostResource::collection($posts);
    }

    public function show(string $slug)
    {
        $post = Post::published()
            ->with([
                'category',
                'place',
                'webmentions' => fn ($q) => $q->verified()->oldest(),
            ])
            ->where('slug', $slug)
            ->firstOrFail();

        return new PostResource($post);
    }
}
