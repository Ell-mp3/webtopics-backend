<?php

namespace App\Services;

use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ActivityPub
{
    private const MAX_ATTACHMENTS = 4;

    public static function username(): string
    {
        return config('blog.activitypub.username');
    }

    public static function domain(): string
    {
        return config('blog.activitypub.domain');
    }

    /** acct:blog@emma.the-hivemind.be */
    public static function acct(): string
    {
        return 'acct:' . self::username() . '@' . self::domain();
    }

    public static function actorUrl(): string
    {
        return url('/ap/actor');
    }

    public static function keyId(): string
    {
        return self::actorUrl() . '#main-key';
    }

    public static function publicKeyPem(): string
    {
        return self::readKey('public.pem');
    }

    public static function privateKeyPem(): string
    {
        return self::readKey('private.pem');
    }

    private static function readKey(string $file): string
    {
        $pem = Storage::disk('local')->get('activitypub/' . $file);

        if (!$pem) {
            throw new RuntimeException('ActivityPub keys missing, run: php artisan ap:keys');
        }

        return $pem;
    }

    public const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public static function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [
            'Content-Type' => 'application/activity+json',
            'Vary' => 'Accept',
        ], JSON_UNESCAPED_SLASHES);
    }

    public static function wantsActivityJson(Request $request): bool
    {
        $accept = strtolower($request->header('Accept', ''));

        return str_contains($accept, 'application/activity+json')
            || (str_contains($accept, 'application/ld+json') && str_contains($accept, 'activitystreams'));
    }

    public static function note(Post $post): array
    {
        $link = e($post->frontendUrl());

        $note = [
            'id' => $post->machineUrl(),
            'type' => 'Note',
            'attributedTo' => self::actorUrl(),
            'content' => '<p><strong>' . e($post->title) . '</strong></p>'
                . $post->content_html
                . '<p><a href="' . $link . '">' . $link . '</a></p>',
            'url' => $post->frontendUrl(),
            'published' => $post->published_at->toIso8601ZuluString(),
            'to' => [self::PUBLIC],
            'cc' => [url('/ap/followers')],
        ];

        $attachments = self::attachments($post);
        if ($attachments !== []) {
            $note['attachment'] = $attachments;
        }

        return $note;
    }

    /**
     * Cover first, then the inline images from the text (max 4, no duplicates).
     * "name" is the alt text Mastodon shows.
     */
    public static function attachments(Post $post): array
    {
        $images = [];

        if ($url = $post->imageUrl()) {
            $images[$url] = $post->image_alt ?? '';
        }

        preg_match_all('/<img\b[^>]*>/i', (string) $post->content_html, $tags);

        foreach ($tags[0] as $tag) {
            if (! preg_match('/\bsrc="([^"]+)"/i', $tag, $src)) {
                continue;
            }

            $url = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5);
            if (! str_starts_with($url, 'https://') && ! str_starts_with($url, 'http://')) {
                continue;
            }

            $alt = preg_match('/\balt="([^"]*)"/i', $tag, $a)
                ? html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5)
                : '';

            $images[$url] ??= $alt;
        }

        return collect($images)
            ->take(self::MAX_ATTACHMENTS)
            ->map(fn (string $alt, string $url) => array_filter([
                'type' => 'Image',
                'mediaType' => Post::mediaTypeFor($url),
                'url' => $url,
                'name' => $alt !== '' ? $alt : null,
            ]))
            ->values()
            ->all();
    }

    public static function create(Post $post): array
    {
        $note = self::note($post);

        return [
            'id' => $post->machineUrl() . '#create',
            'type' => 'Create',
            'actor' => self::actorUrl(),
            'published' => $note['published'],
            'to' => $note['to'],
            'cc' => $note['cc'],
            'object' => $note,
        ];
    }

    public static function update(Post $post): array
    {
        $note = self::note($post) + ['updated' => $post->updated_at->toIso8601ZuluString()];

        return [
            'id' => $post->machineUrl().'#update-'.$post->updated_at->timestamp,
            'type' => 'Update',
            'actor' => self::actorUrl(),
            'published' => $note['updated'],
            'to' => $note['to'],
            'cc' => $note['cc'],
            'object' => $note,
        ];
    }

    public static function deliver(string $inbox, array $activity): void
    {
        $body = json_encode($activity, JSON_UNESCAPED_SLASHES);

        Http::withHeaders(HttpSignature::sign('POST', $inbox, $body) + [
                'Accept' => 'application/activity+json',
            ])
            ->withBody($body, 'application/activity+json')
            ->timeout(15)
            ->post($inbox)
            ->throw();
    }
}
