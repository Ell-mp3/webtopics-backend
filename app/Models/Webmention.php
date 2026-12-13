<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Webmention extends Model
{
    protected $fillable = [
        'post_id',
        'source',
        'target',
        'pair_hash',
        'type',
        'status',
        'rejection_reason',
        'author_name',
        'author_url',
        'author_photo',
        'content',
        'published_at',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'verified_at' => 'datetime',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('status', 'verified');
    }

    public static function hashFor(string $source, string $target): string
    {
        return hash('sha256', $source."\n".$target);
    }
}
