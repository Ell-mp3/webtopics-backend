<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\SentWebmention;
use App\Services\WebmentionSender;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebmentionSendTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
    }

    private function postLinkingTo(string ...$urls): Post
    {
        $links = collect($urls)->map(fn ($url, $i) => "[link {$i}]({$url})")->implode(' and ');

        return Post::factory()->create(['content_md' => "I read {$links}."]);
    }

    public function test_endpoint_from_link_header(): void
    {
        Http::fake([
            'https://friend.example/post/1' => Http::response('<html></html>', 200, [
                'Link' => '<https://friend.example/webmention>; rel="webmention"',
            ]),
            'https://friend.example/webmention' => Http::response('Accepted', 202),
        ]);

        $post = $this->postLinkingTo('https://friend.example/post/1');

        $sent = SentWebmention::sole();
        $this->assertSame('sent', $sent->status);
        $this->assertSame('https://friend.example/webmention', $sent->endpoint);
        $this->assertSame(202, $sent->http_status);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://friend.example/webmention'
            && $request['source'] === $post->machineUrl()
            && $request['target'] === 'https://friend.example/post/1');
    }

    public function test_relative_endpoint_from_html_link_element(): void
    {
        Http::fake([
            'https://other.example/blog/post' => Http::response(
                '<html><head><link rel="webmention" href="/wm/endpoint"></head></html>', 200
            ),
            'https://other.example/wm/endpoint' => Http::response('', 201),
        ]);

        $this->postLinkingTo('https://other.example/blog/post');

        $sent = SentWebmention::sole();
        $this->assertSame('sent', $sent->status);
        $this->assertSame('https://other.example/wm/endpoint', $sent->endpoint);
    }

    public function test_relative_endpoint_from_a_element_keeps_query_string(): void
    {
        Http::fake([
            'https://third.example/blog/post' => Http::response(
                '<html><body><a rel="nofollow webmention" href="endpoint?version=1">wm</a></body></html>', 200
            ),
            'https://third.example/blog/endpoint*' => Http::response('', 202),
        ]);

        $this->postLinkingTo('https://third.example/blog/post');

        $this->assertSame('https://third.example/blog/endpoint?version=1', SentWebmention::sole()->endpoint);
    }

    public function test_target_without_endpoint(): void
    {
        Http::fake(['https://plain.example/*' => Http::response('<html><body>No webmention here</body></html>', 200)]);

        $this->postLinkingTo('https://plain.example/page');

        $this->assertSame('no_endpoint', SentWebmention::sole()->status);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    }

    public function test_rejected_by_endpoint_is_failed(): void
    {
        Http::fake([
            'https://strict.example/post' => Http::response('', 200, ['Link' => '<https://strict.example/wm>; rel=webmention']),
            'https://strict.example/wm' => Http::response('Source does not link to target', 400),
        ]);

        $this->postLinkingTo('https://strict.example/post');

        $sent = SentWebmention::sole();
        $this->assertSame('failed', $sent->status);
        $this->assertSame(400, $sent->http_status);
    }

    public function test_links_to_own_site_are_skipped(): void
    {
        Http::fake();

        $this->postLinkingTo(config('blog.frontend_url').'/posts/other-post', url('/posts/other-post'));

        $this->assertSame(0, SentWebmention::count());
        Http::assertNothingSent();
    }

    public function test_drafts_send_nothing(): void
    {
        Http::fake();

        Post::factory()->draft()->create(['content_md' => '[x](https://friend.example/post/1)']);

        $this->assertSame(0, SentWebmention::count());
        Http::assertNothingSent();
    }

    public function test_resolver_handles_common_cases(): void
    {
        $sender = new WebmentionSender();
        $base = 'https://site.example/a/b/page?x=1#frag';

        $this->assertSame('https://abs.example/wm', $sender->resolve('https://abs.example/wm', $base));
        $this->assertSame('https://site.example/wm', $sender->resolve('/wm', $base));
        $this->assertSame('https://site.example/a/b/wm', $sender->resolve('wm', $base));
        $this->assertSame('https://site.example/a/wm', $sender->resolve('../wm', $base));
        $this->assertSame('https://cdn.example/wm', $sender->resolve('//cdn.example/wm', $base));
        $this->assertSame('https://site.example/a/b/page?x=1', $sender->resolve('', $base));
    }

    public function test_sent_overview_lists_accepted_webmentions_newest_first(): void
    {
        Http::fake([
            'https://friend.example/*' => Http::response('', 200, ['Link' => '<https://friend.example/webmention>; rel="webmention"']),
            'https://friend.example/webmention' => Http::response('', 202),
            'https://plain.example/*' => Http::response('<html></html>', 200),
        ]);

        $this->postLinkingTo('https://friend.example/post/1', 'https://plain.example/page');

        $this->getJson('/api/webmentions/sent')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.target', 'https://friend.example/post/1')
            ->assertJsonPath('data.0.status', 'sent');

        $this->getJson('/api/webmentions/sent?status=all')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }
}
