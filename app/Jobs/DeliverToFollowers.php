<?php

namespace App\Jobs;

use App\Models\Follower;
use App\Models\Post;
use App\Services\ActivityPub;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverToFollowers implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public Post $post,
        public string $type = 'Create',
    ) {}

    public function handle(): void
    {
        $activity = ['@context' => 'https://www.w3.org/ns/activitystreams'] + match ($this->type) {
                'Update' => ActivityPub::update($this->post),
                default => ActivityPub::create($this->post),
            };

        Follower::query()
            ->get(['inbox_url', 'shared_inbox_url'])
            ->map(fn (Follower $follower) => $follower->shared_inbox_url ?: $follower->inbox_url)
            ->unique()
            ->each(fn (string $inbox) => DeliverActivity::dispatch($inbox, $activity));
    }
}
