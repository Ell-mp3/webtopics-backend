<?php

namespace App\Jobs;

use App\Services\ActivityPub;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeliverActivity implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public array $backoff = [30, 120, 600, 1800];

    public function __construct(
        public string $inbox,
        public array $activity,
    ) {}

    public function handle(): void
    {
        ActivityPub::deliver($this->inbox, $this->activity);
    }
}
