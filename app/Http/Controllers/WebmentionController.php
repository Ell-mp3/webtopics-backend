<?php

namespace App\Http\Controllers;

use App\Jobs\VerifyWebmention;
use App\Models\Webmention;
use App\Services\WebmentionTargets;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class WebmentionController extends Controller
{
    public function store(Request $request, WebmentionTargets $targets): Response
    {
        $validator = Validator::make($request->all(), [
            'source' => ['required', 'string', 'max:2000', 'url:http,https'],
            'target' => ['required', 'string', 'max:2000', 'url:http,https'],
        ]);

        if ($validator->fails()) {
            return $this->plain($validator->errors()->first(), 400);
        }

        $source = $request->string('source')->trim()->value();
        $target = $request->string('target')->trim()->value();

        if (WebmentionTargets::normalize($source) === WebmentionTargets::normalize($target)) {
            return $this->plain('source and target must be different URLs.', 400);
        }

        $post = $targets->resolvePost($target);

        if ($post === null) {
            return $this->plain('target is not a post on this site.', 400);
        }

        $webmention = Webmention::updateOrCreate(
            ['pair_hash' => Webmention::hashFor($source, $target)],
            [
                'post_id' => $post->id,
                'source' => $source,
                'target' => $target,
                'status' => 'pending',
                'rejection_reason' => null,
            ],
        );

        VerifyWebmention::dispatch($webmention);

        return $this->plain('Accepted. The webmention will be verified shortly.', 202);
    }

    private function plain(string $message, int $status): Response
    {
        return response($message, $status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
