<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

class FeedController extends Controller
{
    private const LIMIT = 20;

    public function index(): Response
    {
        return $this->render(
            query: Post::published(),
            title: config('app.name'),
            link: config('blog.frontend_url'),
            description: 'Everything I blog about: tech, hobbies, trips and frustrations.',
        );
    }

    public function category(Category $category): Response
    {
        return $this->render(
            query: $category->posts()->published()->getQuery(),
            title: config('app.name')." – {$category->name}",
            link: config('blog.frontend_url')."/categories/{$category->slug}",
            description: "Posts in the category {$category->name}.",
        );
    }

    private function render(Builder $query, string $title, string $link, string $description): Response
    {
        $posts = $query
            ->with('category')
            ->latest('published_at')
            ->limit(self::LIMIT)
            ->get();

        $body = view('feeds.rss', [
            'title' => $title,
            'link' => $link,
            'description' => $description,
            'selfUrl' => url()->current(),
            'posts' => $posts,
            'lastBuildDate' => $posts->first()?->published_at ?? now(),
        ])->render();

        return response('<?xml version="1.0" encoding="UTF-8"?>'."\n".ltrim($body), 200, [
            'Content-Type' => 'application/rss+xml; charset=UTF-8',
        ]);
    }
}
