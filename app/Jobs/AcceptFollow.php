<?php

namespace App\Jobs;

use App\Models\Follower;
use App\Services\ActivityPub;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class AcceptFollow implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [10, 60, 300, 900];

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Follower $follower,
        public array $follow,
    ) {}

    public function handle(): void
    {
        ActivityPub::deliver($this->follower->inbox_url, [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => ActivityPub::actorUrl().'#accepts/'.Str::uuid(),
            'type' => 'Accept',
            'actor' => ActivityPub::actorUrl(),
            'object' => $this->follow,
        ]);
    }
}
