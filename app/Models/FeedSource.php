<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FeedSource extends Model
{
    protected $fillable = ['title', 'url', 'site_url'];
}
