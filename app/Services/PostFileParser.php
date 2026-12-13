<?php

namespace App\Services;

use App\Models\Post;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads one Markdown post with YAML front matter:
 *
 *   ---
 *   title: Weekend in Brugge
 *   category: reizen
 *   place: Brugge
 *   published_at: "2026-12-20 10:00"
 *   image: brugge-belfort.jpg            (optional, file in public/media/posts)
 *   image_alt: Het Belfort bij avond     (required when image is set)
 *   ---
 *   Text in **Markdown**… ![alt](andere-foto.jpg)
 */
class PostFileParser
{
    public const TIMEZONE = 'Europe/Brussels';

    private const STATUSES = ['draft', 'published'];

    /**
     * @return array{slug: string, title: string, summary: ?string, content_md: string, category: string, place: ?string, image: ?string, image_alt: ?string, status: string, published_at: ?Carbon}
     *
     * @throws InvalidArgumentException when the file is not valid
     */
    public function parse(string $contents, string $filename): array
    {
        if (! preg_match('/\A\s*---\R(.*?)\R---\R?(.*)\z/s', $contents, $m)) {
            throw new InvalidArgumentException('front matter between two --- lines is missing');
        }

        try {
            $meta = Yaml::parse($m[1]) ?? [];
        } catch (ParseException $e) {
            throw new InvalidArgumentException('invalid YAML: '.$e->getMessage());
        }

        if (! is_array($meta)) {
            throw new InvalidArgumentException('front matter must be "key: value" lines');
        }

        $title = trim((string) ($meta['title'] ?? ''));
        $body = trim($m[2]);
        $category = trim((string) ($meta['category'] ?? ''));
        $place = isset($meta['place']) ? trim((string) $meta['place']) : null;
        $status = (string) ($meta['status'] ?? 'published');
        $summary = isset($meta['summary']) ? trim((string) $meta['summary']) : null;
        $image = isset($meta['image']) ? trim((string) $meta['image']) : '';
        $imageAlt = isset($meta['image_alt']) ? trim((string) $meta['image_alt']) : '';

        $slugSource = $meta['slug'] ?? preg_replace('/^\d{4}-\d{2}-\d{2}-/', '', pathinfo($filename, PATHINFO_FILENAME));
        $slug = Str::slug((string) $slugSource);

        if ($title === '') {
            throw new InvalidArgumentException('title is missing');
        }
        if ($body === '') {
            throw new InvalidArgumentException('the post has no text');
        }
        if ($category === '') {
            throw new InvalidArgumentException('category is missing');
        }
        if ($slug === '') {
            throw new InvalidArgumentException('could not make a slug, add "slug:" to the front matter');
        }
        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException("status must be draft or published, not '{$status}'");
        }

        if ($image !== '') {
            $isLocal = Post::isLocalMedia($image);
            $isUrl = (bool) preg_match('#^https?://#i', $image);

            if ((! $isLocal && ! $isUrl) || ($isLocal && (str_contains($image, '..') || str_contains($image, '\\')))) {
                throw new InvalidArgumentException(
                    "image must be a file name in public/".Post::MEDIA_DIR." or a full https:// URL, not '{$image}'"
                );
            }
            if ($imageAlt === '') {
                throw new InvalidArgumentException('image_alt is missing: describe the cover image (alt text, also shown on Mastodon)');
            }
        }

        return [
            'slug' => $slug,
            'title' => $title,
            'summary' => $summary === '' ? null : $summary,
            'content_md' => $body,
            'category' => $category,
            'place' => $place === '' ? null : $place,
            'image' => $image === '' ? null : $image,
            'image_alt' => $image === '' ? null : $imageAlt,
            'status' => $status,
            'published_at' => $status === 'published' ? $this->date($meta['published_at'] ?? null) : null,
        ];
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return match (true) {
                is_int($value) => Carbon::createFromTimestamp($value, 'UTC'),
                $value instanceof \DateTimeInterface => Carbon::instance($value)->utc(),
                default => Carbon::parse((string) $value, self::TIMEZONE)->utc(),
            };
        } catch (\Throwable) {
            throw new InvalidArgumentException('published_at is not a valid date: '.json_encode($value));
        }
    }
}
