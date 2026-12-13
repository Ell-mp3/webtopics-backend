<?php
namespace App\Http\Controllers\ActivityPub;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\ActivityPub;
use Illuminate\Http\JsonResponse;

class OutboxController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $posts = Post::published()
            ->latest('published_at')
            ->limit(20)
            ->get();

        return ActivityPub::json([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => url('/ap/outbox'),
            'type' => 'OrderedCollection',
            'totalItems' => Post::published()->count(),
            'orderedItems' => $posts->map(fn (Post $post) => ActivityPub::create($post))->values(),
        ]);
    }
}
