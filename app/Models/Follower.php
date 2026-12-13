<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Follower extends Model
{
    protected $fillable = [
        'actor_url',
        'inbox_url',
        'shared_inbox_url',
        'follow_activity_id',
    ];
}
