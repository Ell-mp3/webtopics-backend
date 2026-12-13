<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\SentWebmention */
class SentWebmentionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'target' => $this->target,
            'endpoint' => $this->endpoint,
            'status' => $this->status,
            'http_status' => $this->http_status,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'post' => $this->whenLoaded('post', fn () => [
                'title' => $this->post->title,
                'slug' => $this->post->slug,
                'url' => $this->post->frontendUrl(),
            ]),
        ];
    }
}
