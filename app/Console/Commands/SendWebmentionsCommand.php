<?php

namespace App\Console\Commands;

use App\Jobs\SendWebmentions;
use App\Models\Post;
use Illuminate\Console\Command;

class SendWebmentionsCommand extends Command
{
    protected $signature = 'webmentions:send {slug : The slug of the post}';

    protected $description = 'Send webmentions to all external links in a post and show the result';

    public function handle(): int
    {
        $post = Post::where('slug', $this->argument('slug'))->first();

        if ($post === null) {
            $this->error('No post with that slug.');

            return self::FAILURE;
        }

        SendWebmentions::dispatchSync($post);

        $rows = $post->sentWebmentions()
            ->latest('sent_at')
            ->get(['target', 'endpoint', 'status', 'http_status'])
            ->toArray();

        if ($rows === []) {
            $this->info('No external links found in this post (or it is not published).');

            return self::SUCCESS;
        }

        $this->table(['Target', 'Endpoint', 'Status', 'HTTP'], $rows);

        return self::SUCCESS;
    }
}
