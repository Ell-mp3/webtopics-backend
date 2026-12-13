<?php

namespace App\Http\Controllers\ActivityPub;

use App\Http\Controllers\Controller;
use App\Services\ActivityPub;
use Illuminate\Http\JsonResponse;

class ActorController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $actor = ActivityPub::actorUrl();

        return response()->json([
            '@context' => [
                'https://www.w3.org/ns/activitystreams',
                'https://w3id.org/security/v1',
            ],
            'id' => $actor,
            'type' => 'Person',
            'preferredUsername' => ActivityPub::username(),
            'name' => config('app.name'),
            'summary' => '<p>Blog van '.e(config('blog.author.name')).'</p>',
            'url' => config('blog.frontend_url'),
            'inbox' => url('/ap/inbox'),
            'outbox' => url('/ap/outbox'),
            'followers' => url('/ap/followers'),
            'manuallyApprovesFollowers' => false,
            'discoverable' => true,
            'publicKey' => [
                'id' => ActivityPub::keyId(),
                'owner' => $actor,
                'publicKeyPem' => ActivityPub::publicKeyPem(),
            ],
        ], 200, ['Content-Type' => 'application/activity+json'], JSON_UNESCAPED_SLASHES);
    }
}
