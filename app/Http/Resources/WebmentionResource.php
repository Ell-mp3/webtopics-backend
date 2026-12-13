<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Webmention */
class WebmentionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'source' => $this->source,
            'target' => $this->target,
            'author' => [
                'name' => $this->author_name,
                'url' => $this->author_url,
                'photo' => $this->author_photo,
            ],
            'content' => $this->content,
            'published_at' => $this->published_at?->toIso8601String(),
            'received_at' => $this->created_at?->toIso8601String(),
            'post' => $this->whenLoaded('post', fn () => [
                'title' => $this->post->title,
                'slug' => $this->post->slug,
                'url' => $this->post->frontendUrl(),
            ]),
        ];
    }
}
