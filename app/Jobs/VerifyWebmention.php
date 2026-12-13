<?php

namespace App\Jobs;

use App\Models\Webmention;
use App\Services\WebmentionTargets;
use DOMDocument;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class VerifyWebmention implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 30;

    public function __construct(public Webmention $webmention) {}

    public function handle(WebmentionTargets $targets): void
    {
        $webmention = $this->webmention;

        $response = Http::timeout(10)
            ->withHeaders(['User-Agent' => 'WebTopicsBlog Webmention/1.0 (+'.config('blog.frontend_url').')'])
            ->get($webmention->source);

        if ($response->status() === 410) {
            $this->reject('Source returned 410 Gone (deleted).');

            return;
        }

        if (! $response->successful()) {
            $this->reject("Source returned HTTP {$response->status()}.");

            return;
        }

        $html = $response->body();
        $ourUrls = $targets->urlsFor($webmention->post);

        if (! $this->linksTo($html, $webmention->source, $ourUrls)) {
            $this->reject('Source does not link to the target.');

            return;
        }

        $webmention->update([
            ...$this->parseMicroformats($html, $webmention->source, $ourUrls),
            'status' => 'verified',
            'rejection_reason' => null,
            'verified_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->reject('Source could not be fetched: '.Str::limit($exception?->getMessage() ?? 'unknown error', 200));
    }

    private function reject(string $reason): void
    {
        $this->webmention->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
            'verified_at' => null,
        ]);
    }

    private function linksTo(string $html, string $sourceUrl, array $ourUrls): bool
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_use_internal_errors($previous);

        foreach (['a', 'link'] as $tag) {
            foreach ($dom->getElementsByTagName($tag) as $element) {
                $href = $this->absolute($element->getAttribute('href'), $sourceUrl);

                if ($href !== null && in_array(WebmentionTargets::normalize($href), $ourUrls, true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function absolute(string $href, string $base): ?string
    {
        $href = trim($href);

        if ($href === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        $parts = parse_url($base);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        if (str_starts_with($href, '//')) {
            return "{$scheme}:{$href}";
        }

        if (str_starts_with($href, '/')) {
            return "{$scheme}://{$host}{$port}{$href}";
        }

        return null;
    }

    private function parseMicroformats(string $html, string $sourceUrl, array $ourUrls): array
    {
        $mf = \Mf2\parse($html, $sourceUrl);
        $entry = $this->findEntry($mf['items'] ?? []);

        if ($entry === null) {
            return ['type' => 'mention'];
        }

        $props = $entry['properties'] ?? [];
        $author = $props['author'][0] ?? null;

        return [
            'type' => $this->type($props, $ourUrls),
            'author_name' => $this->authorValue($author, 'name'),
            'author_url' => $this->authorValue($author, 'url'),
            'author_photo' => $this->authorValue($author, 'photo'),
            'content' => $this->content($props),
            'published_at' => $this->date($props['published'][0] ?? null),
        ];
    }

    private function findEntry(array $items): ?array
    {
        foreach ($items as $item) {
            if (in_array('h-entry', $item['type'] ?? [], true)) {
                return $item;
            }

            if ($found = $this->findEntry($item['children'] ?? [])) {
                return $found;
            }
        }

        return null;
    }

    private function type(array $props, array $ourUrls): string
    {
        $map = ['like-of' => 'like', 'repost-of' => 'repost', 'in-reply-to' => 'reply'];

        foreach ($map as $property => $type) {
            foreach ($props[$property] ?? [] as $value) {
                $url = is_array($value) ? ($value['properties']['url'][0] ?? $value['value'] ?? null) : $value;

                if (is_string($url) && in_array(WebmentionTargets::normalize($url), $ourUrls, true)) {
                    return $type;
                }
            }
        }

        return 'mention';
    }

    private function authorValue(mixed $author, string $key): ?string
    {
        if (is_string($author)) {
            return match ($key) {
                'url' => filter_var($author, FILTER_VALIDATE_URL) ? $author : null,
                'name' => filter_var($author, FILTER_VALIDATE_URL) ? null : $author,
                default => null,
            };
        }

        $value = $author['properties'][$key][0] ?? null;

        if (is_array($value)) {
            $value = $value['value'] ?? null;
        }

        return is_string($value) ? Str::limit($value, 2000, '') : null;
    }

    private function content(array $props): ?string
    {
        $content = $props['content'][0] ?? $props['summary'][0] ?? null;

        if (is_array($content)) {
            $content = $content['value'] ?? strip_tags($content['html'] ?? '');
        }

        return is_string($content) && trim($content) !== ''
            ? Str::limit(trim($content), 1000)
            : null;
    }

    private function date(mixed $value): ?Carbon
    {
        try {
            return is_string($value) ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
