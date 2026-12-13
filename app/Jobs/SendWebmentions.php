<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\SentWebmention;
use App\Services\WebmentionSender;
use DOMDocument;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWebmentions implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public Post $post) {}

    public function handle(WebmentionSender $sender): void
    {
        $post = $this->post->fresh();

        if ($post === null || ! Post::published()->whereKey($post->id)->exists()) {
            return;
        }

        $source = $post->machineUrl();

        foreach ($this->externalLinks($post->content_html) as $target) {
            $result = $sender->send($source, $target);

            SentWebmention::updateOrCreate(
                ['post_id' => $post->id, 'target_hash' => hash('sha256', $target)],
                [
                    'target' => $target,
                    ...$result,
                    'sent_at' => now(),
                ],
            );
        }
    }

    private function externalLinks(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_use_internal_errors($previous);

        $ownHosts = array_filter([
            parse_url(config('blog.frontend_url'), PHP_URL_HOST),
            parse_url(config('app.url'), PHP_URL_HOST),
        ]);

        $links = [];

        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = preg_replace('/#.*$/', '', trim($a->getAttribute('href')));

            if (! preg_match('#^https?://#i', $href)) {
                continue;
            }

            if (in_array(parse_url($href, PHP_URL_HOST), $ownHosts, true)) {
                continue;
            }

            $links[$href] = true;
        }

        return array_keys($links);
    }
}
