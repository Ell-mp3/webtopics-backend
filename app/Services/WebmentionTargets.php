<?php

namespace App\Services;

use App\Models\Post;

class WebmentionTargets
{
    public static function normalize(string $url): string
    {
        $url = preg_replace('/#.*$/', '', trim($url));

        return rtrim($url, '/');
    }

    public function resolvePost(string $target): ?Post
    {
        $target = strtok(self::normalize($target), '?');

        foreach ($this->postPrefixes() as $prefix) {
            if (! str_starts_with($target, $prefix)) {
                continue;
            }

            $slug = substr($target, strlen($prefix));

            if ($slug !== '' && ! str_contains($slug, '/')) {
                return Post::published()->where('slug', $slug)->first();
            }
        }

        return null;
    }

    public function urlsFor(Post $post): array
    {
        return array_values(array_unique([
            self::normalize($post->frontendUrl()),
            self::normalize($post->machineUrl()),
        ]));
    }

    private function postPrefixes(): array
    {
        return array_unique([
            config('blog.frontend_url').'/posts/',
            rtrim(url('/posts'), '/').'/',
        ]);
    }
}
