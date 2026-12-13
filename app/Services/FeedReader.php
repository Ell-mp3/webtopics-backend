<?php

namespace App\Services;

use App\Models\FeedSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

class FeedReader
{
    private const CACHE_MINUTES = 15;

    private const CACHE_VERSION = 'v3';

    private const MEDIA_NS = 'http://search.yahoo.com/mrss/';

    /**
     * All items of all sources, newest first (items without a date last).
     *
     * @return array{items: Collection, errors: Collection}
     */
    public function merged(Collection $sources): array
    {
        $items = collect();
        $errors = collect();

        foreach ($sources as $source) {
            $result = $this->forSource($source);

            if ($result === null) {
                $errors->push(['source' => $source->title, 'url' => $source->url]);
                continue;
            }

            $items = $items->merge($result);
        }

        return [
            'items' => $items
                ->sortByDesc(fn (array $item) => $item['published_at'] ?? '')
                ->values(),
            'errors' => $errors,
        ];
    }

    public function forSource(FeedSource $source): ?array
    {
        $key = 'feed-source:'.self::CACHE_VERSION.":{$source->id}:".md5($source->url);

        if ($cached = Cache::get($key)) {
            return $cached;
        }

        $items = $this->fetch($source);

        if ($items !== null) {
            Cache::put($key, $items, now()->addMinutes(self::CACHE_MINUTES));
        }

        return $items;
    }

    private function fetch(FeedSource $source): ?array
    {
        try {
            $response = Http::timeout(8)
                ->withHeaders(['User-Agent' => 'WebTopicsBlog/1.0 (+'.config('blog.frontend_url').')'])
                ->get($source->url);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($response->body(), SimpleXMLElement::class, LIBXML_NOCDATA);
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            return null;
        }

        $items = match (true) {
            isset($xml->channel) => $this->parseRss($xml),
            $xml->getName() === 'feed' => $this->parseAtom($xml),
            default => null,
        };

        if ($items === null) {
            return null;
        }

        return array_map(fn (array $item) => $item + [
                'source' => $source->title,
                'source_id' => $source->id,
                'source_url' => $source->site_url ?? $source->url,
            ], $items);
    }

    private function parseRss(SimpleXMLElement $xml): array
    {
        $items = [];

        foreach ($xml->channel->item as $item) {
            $text = (string) $item->description;

            $items[] = [
                'title' => $this->clean((string) $item->title),
                'url' => trim((string) $item->link) ?: trim((string) $item->guid),
                'published_at' => $this->date((string) $item->pubDate),
                'summary' => $this->summary($text !== '' ? $text : $this->mediaDescription($item)),
                'image' => $this->image($item),
            ];
        }

        return $items;
    }

    private function parseAtom(SimpleXMLElement $xml): array
    {
        $items = [];

        foreach ($xml->entry as $entry) {
            $text = (string) ($entry->summary ?: $entry->content);

            $items[] = [
                'title' => $this->clean((string) $entry->title),
                'url' => $this->atomLink($entry),
                'published_at' => $this->date((string) ($entry->published ?: $entry->updated)),
                'summary' => $this->summary($text !== '' ? $text : $this->mediaDescription($entry)),
                'image' => $this->image($entry),
            ];
        }

        return $items;
    }

    private function atomLink(SimpleXMLElement $entry): string
    {
        foreach ($entry->link as $link) {
            $rel = (string) $link['rel'];
            if ($rel === '' || $rel === 'alternate') {
                return (string) $link['href'];
            }
        }

        return (string) ($entry->link['href'] ?? $entry->id);
    }

    private function image(SimpleXMLElement $node): ?string
    {
        foreach ($this->mediaScopes($node) as $media) {
            foreach ($media->thumbnail as $thumbnail) {
                if ($url = $this->imageUrl((string) $thumbnail->attributes()['url'])) {
                    return $url;
                }
            }

            foreach ($media->content as $content) {
                $attributes = $content->attributes();
                $isImage = str_starts_with((string) $attributes['type'], 'image/')
                    || (string) $attributes['medium'] === 'image';

                if ($isImage && $url = $this->imageUrl((string) $attributes['url'])) {
                    return $url;
                }
            }
        }

        foreach ($node->enclosure as $enclosure) {
            if (str_starts_with((string) $enclosure['type'], 'image/')
                && $url = $this->imageUrl((string) $enclosure['url'])) {
                return $url;
            }
        }

        return null;
    }

    private function mediaDescription(SimpleXMLElement $node): string
    {
        foreach ($this->mediaScopes($node) as $media) {
            $description = trim((string) $media->description);
            if ($description !== '') {
                return $description;
            }
        }

        return '';
    }

    /** @return SimpleXMLElement[] the media:* children of the item, and of its <media:group> */
    private function mediaScopes(SimpleXMLElement $node): array
    {
        $media = $node->children(self::MEDIA_NS);
        $scopes = [$media];

        foreach ($media->group as $group) {
            $scopes[] = $group->children(self::MEDIA_NS);
        }

        return $scopes;
    }

    private function imageUrl(string $url): ?string
    {
        $url = trim($url);

        return Str::startsWith($url, ['https://', 'http://']) && filter_var($url, FILTER_VALIDATE_URL)
            ? $url
            : null;
    }

    private function date(string $value): ?string
    {
        try {
            return $value !== '' ? Carbon::parse($value)->utc()->toIso8601String() : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function summary(string $html): string
    {
        return Str::limit($this->clean(strip_tags($html)), 200);
    }

    private function clean(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
    }
}
