<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Webmention;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebmentionReceiveTest extends TestCase
{
    use RefreshDatabase;

    private Post $blogPost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
        $this->blogPost = Post::factory()->create();
    }

    private function sourcePage(string $body): void
    {
        Http::fake([
            'https://friend.example/*' => Http::response(
                "<!doctype html><html><body>{$body}</body></html>",
                200,
                ['Content-Type' => 'text/html'],
            ),
        ]);
    }

    private function send(string $source, ?string $target = null)
    {
        return $this->post('/webmention', [
            'source' => $source,
            'target' => $target ?? $this->blogPost->frontendUrl(),
        ]);
    }

    public function test_valid_mention_is_accepted_and_verified(): void
    {
        $this->sourcePage(<<<HTML
            <article class="h-entry">
                <p class="e-content">Nice post: <a href="{$this->blogPost->frontendUrl()}">read it</a></p>
                <a class="p-author h-card" href="https://friend.example">Friend</a>
            </article>
        HTML);

        $this->send('https://friend.example/notes/1')->assertStatus(202);

        $webmention = Webmention::sole();
        $this->assertSame('verified', $webmention->status);
        $this->assertSame('mention', $webmention->type);
        $this->assertSame('Friend', $webmention->author_name);
        $this->assertNotNull($webmention->verified_at);
    }

    public function test_like_is_recognised(): void
    {
        $this->sourcePage(<<<HTML
            <div class="h-entry">
                <a class="u-like-of" href="{$this->blogPost->frontendUrl()}">liked</a>
            </div>
        HTML);

        $this->send('https://friend.example/likes/1')->assertStatus(202);

        $this->assertSame('like', Webmention::sole()->type);
    }

    public function test_reply_is_recognised(): void
    {
        $this->sourcePage(<<<HTML
            <div class="h-entry">
                <a class="u-in-reply-to" href="{$this->blogPost->frontendUrl()}">in reply to</a>
                <p class="e-content">I fully agree!</p>
            </div>
        HTML);

        $this->send('https://friend.example/replies/1')->assertStatus(202);

        $webmention = Webmention::sole();
        $this->assertSame('reply', $webmention->type);
        $this->assertStringContainsString('I fully agree', $webmention->content);
    }

    public function test_source_without_link_is_rejected(): void
    {
        $this->sourcePage('<p>No link to the post here.</p>');

        $this->send('https://friend.example/spam')->assertStatus(202);

        $webmention = Webmention::sole();
        $this->assertSame('rejected', $webmention->status);
        $this->assertSame('Source does not link to the target.', $webmention->rejection_reason);
    }

    public function test_source_that_is_gone_is_rejected(): void
    {
        Http::fake(['https://friend.example/*' => Http::response('', 410)]);

        $this->send('https://friend.example/deleted')->assertStatus(202);

        $this->assertSame('rejected', Webmention::sole()->status);
    }

    public function test_target_that_is_not_ours_gives_400(): void
    {
        $this->send('https://friend.example/x', 'https://someone-else.example/post')
            ->assertStatus(400);

        $this->assertSame(0, Webmention::count());
    }

    public function test_source_equal_to_target_gives_400(): void
    {
        $url = $this->blogPost->frontendUrl();

        $this->send($url, $url)->assertStatus(400);
    }

    public function test_missing_parameters_give_400(): void
    {
        $this->post('/webmention', [])->assertStatus(400);
    }

    public function test_resending_updates_instead_of_duplicating(): void
    {
        $this->sourcePage("<a href=\"{$this->blogPost->frontendUrl()}\">link</a>");

        $this->send('https://friend.example/notes/1')->assertStatus(202);
        $this->send('https://friend.example/notes/1')->assertStatus(202);

        $this->assertSame(1, Webmention::count());
    }
}
