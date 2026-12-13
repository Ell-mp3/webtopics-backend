<?php

namespace App\Http\Controllers\ActivityPub;

use App\Http\Controllers\Controller;
use App\Services\ActivityPub;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebFingerController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $resource = $request->query('resource');

        if (! $resource) {
            return response()->json(['error' => 'The resource parameter is required.'], 400);
        }

        $known = array_map('strtolower', [ActivityPub::acct(), ActivityPub::actorUrl()]);

        if (! in_array(strtolower($resource), $known, true)) {
            return response()->json(['error' => 'Unknown resource.'], 404);
        }

        return response()->json([
            'subject' => ActivityPub::acct(),
            'aliases' => [ActivityPub::actorUrl(), config('blog.frontend_url')],
            'links' => [
                [
                    'rel' => 'self',
                    'type' => 'application/activity+json',
                    'href' => ActivityPub::actorUrl(),
                ],
                [
                    'rel' => 'http://webfinger.net/rel/profile-page',
                    'type' => 'text/html',
                    'href' => config('blog.frontend_url'),
                ],
            ],
        ], 200, [
            'Content-Type' => 'application/jrd+json',
            'Access-Control-Allow-Origin' => '*',
        ], JSON_UNESCAPED_SLASHES);
    }
}
