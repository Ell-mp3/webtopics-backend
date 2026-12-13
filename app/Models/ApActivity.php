<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApActivity extends Model
{
    protected $fillable = [
        'type',
        'activity_id',
        'actor_url',
        'signature_valid',
        'status',
        'error',
        'payload',
    ];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'payload' => 'array',
        ];
    }
}
