<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Post */
class PostResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'summary' => $this->summary,
            'content_html' => $this->when($request->routeIs('posts.show'), $this->content_html),
            'published_at' => $this->published_at?->toIso8601String(),
            'url' => $this->frontendUrl(),
            'image' => $this->image ? [
                'url' => $this->imageUrl(),
                'alt' => $this->image_alt ?? '',
            ] : null,
            'category' => $this->whenLoaded('category', fn () => [
                'name' => $this->category->name,
                'slug' => $this->category->slug,
            ]),
            'place' => $this->whenLoaded('place', fn () => $this->place ? [
                'id' => $this->place->id,
                'name' => $this->place->name,
                'lat' => $this->place->lat,
                'lng' => $this->place->lng,
                'wikidata_id' => $this->place->wikidata_id,
            ] : null),

            'webmentions' => $this->whenLoaded('webmentions', fn () => $this->groupedWebmentions()),
        ];
    }

    private function groupedWebmentions(): array
    {
        $groups = [
            'likes' => 'like',
            'reposts' => 'repost',
            'replies' => 'reply',
            'mentions' => 'mention',
        ];

        $result = ['counts' => []];

        foreach ($groups as $key => $type) {
            $items = $this->webmentions->where('type', $type)->values();

            $result['counts'][$key] = $items->count();
            $result[$key] = WebmentionResource::collection($items);
        }

        return $result;
    }
}
