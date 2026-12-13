<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SentWebmentionResource;
use App\Http\Resources\WebmentionResource;
use App\Models\SentWebmention;
use App\Models\Webmention;
use Illuminate\Http\Request;

class WebmentionController extends Controller
{
    public function received()
    {
        $webmentions = Webmention::verified()
            ->with('post')
            ->latest()
            ->latest('id')
            ->limit(10)
            ->get();

        return WebmentionResource::collection($webmentions);
    }


    public function sent(Request $request)
    {
        $sent = SentWebmention::query()
            ->with('post')
            ->when($request->query('status') !== 'all', fn ($q) => $q->where('status', 'sent'))
            ->latest('sent_at')
            ->latest('id')
            ->limit(20)
            ->get();

        return SentWebmentionResource::collection($sent);
    }
}
