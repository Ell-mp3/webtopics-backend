<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Place extends Model
{
    protected $fillable = ['name', 'lat', 'lng', 'wikidata_id', 'description'];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function wikidataUri(): ?string
    {
        return $this->wikidata_id
            ? "http://www.wikidata.org/entity/{$this->wikidata_id}"
            : null;
    }
}
