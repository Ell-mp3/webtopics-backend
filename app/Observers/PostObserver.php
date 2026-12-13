<?php

namespace App\Observers;

use App\Jobs\DeliverToFollowers;
use App\Jobs\SendWebmentions;
use App\Models\Post;
use Illuminate\Support\Str;

class PostObserver
{
    public function saving(Post $post): void
    {
        if (blank($post->slug)) {
            $post->slug = $this->uniqueSlug($post);
        }

        if ($post->isDirty('content_md') || blank($post->content_html)) {
            $post->content_html = Post::renderContent($post->content_md ?? '');
        }

        if ($post->status === 'published' && $post->published_at === null) {
            $post->published_at = now();
        }
    }

    public function saved(Post $post): void
    {
        if ($post->status !== 'published') {
            return;
        }

        $newlyPublished = $post->wasRecentlyCreated || $post->wasChanged('status');

        if ($newlyPublished || $post->wasChanged('content_md')) {
            SendWebmentions::dispatch($post);
        }

        if ($post->published_at?->isFuture()) {
            return;
        }

        if ($newlyPublished) {
            DeliverToFollowers::dispatch($post, 'Create');
        } elseif ($post->wasChanged(['title', 'content_md', 'image', 'image_alt'])) {
            DeliverToFollowers::dispatch($post, 'Update');
        }
    }

    private function uniqueSlug(Post $post): string
    {
        $base = Str::slug($post->title) ?: 'post';
        $slug = $base;
        $i = 2;

        while (Post::where('slug', $slug)->whereKeyNot($post->getKey())->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }
}
