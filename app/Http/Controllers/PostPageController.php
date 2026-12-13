<?php

namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\ActivityPub;
use Illuminate\Http\Request;

class PostPageController extends Controller
{
    public function show(Request $request, string $slug)
    {
        $post = Post::published()
            ->with(['category', 'place'])
            ->where('slug', $slug)
            ->firstOrFail();

        if (ActivityPub::wantsActivityJson($request)) {
            return ActivityPub::json(
                ['@context' => 'https://www.w3.org/ns/activitystreams'] + ActivityPub::note($post)
            );
        }

        return response()
            ->view('posts.show', ['post' => $post])
            ->header('Vary', 'Accept');
    }
}
