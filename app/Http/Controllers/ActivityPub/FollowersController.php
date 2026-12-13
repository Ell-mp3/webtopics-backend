<?php

namespace App\Http\Controllers\ActivityPub;

use App\Http\Controllers\Controller;
use App\Models\Follower;
use App\Services\ActivityPub;
use Illuminate\Http\JsonResponse;

class FollowersController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return ActivityPub::json([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => url('/ap/followers'),
            'type' => 'OrderedCollection',
            'totalItems' => Follower::count(),
            'orderedItems' => Follower::latest()->pluck('actor_url'),
        ]);
    }
}
