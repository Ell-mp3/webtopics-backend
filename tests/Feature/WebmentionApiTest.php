<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Webmention;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebmentionApiTest extends TestCase
{
    use RefreshDatabase;

    private Post $blogPost;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
        $this->blogPost = Post::factory()->create();
    }

    private function webmention(array $attributes = []): Webmention
    {
        static $i = 0;
        $i++;
        $source = "https://friend.example/notes/{$i}";

        return Webmention::create([
            'post_id' => $this->blogPost->id,
            'source' => $source,
            'target' => $this->blogPost->frontendUrl(),
            'pair_hash' => Webmention::hashFor($source, $this->blogPost->frontendUrl()),
            'type' => 'mention',
            'status' => 'verified',
            'author_name' => "Friend {$i}",
            'verified_at' => now(),
            ...$attributes,
        ]);
    }

    public function test_received_returns_last_10_verified_newest_first(): void
    {
        foreach (range(1, 12) as $n) {
            $this->webmention()->forceFill(['created_at' => now()->subMinutes(100 - $n)])->save();
        }
        $rejected = $this->webmention(['status' => 'rejected']);

        $response = $this->getJson('/api/webmentions/received')->assertOk();

        $data = $response->json('data');
        $this->assertCount(10, $data);
        $this->assertNotContains($rejected->id, array_column($data, 'id'));

        $dates = array_column($data, 'received_at');
        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates);

        $response->assertJsonStructure([
            'data' => [['id', 'type', 'source', 'received_at', 'author' => ['name', 'url', 'photo'], 'post' => ['title', 'slug', 'url']]],
        ]);
    }

    public function test_post_shows_webmentions_grouped_by_type(): void
    {
        $this->webmention(['type' => 'like']);
        $this->webmention(['type' => 'like']);
        $this->webmention(['type' => 'reply', 'content' => 'Great post!']);
        $this->webmention(['type' => 'repost']);
        $this->webmention(['type' => 'mention']);
        $this->webmention(['type' => 'like', 'status' => 'rejected']);

        $response = $this->getJson("/api/posts/{$this->blogPost->slug}")->assertOk();

        $response->assertJsonPath('data.webmentions.counts', [
            'likes' => 2,
            'reposts' => 1,
            'replies' => 1,
            'mentions' => 1,
        ]);
        $response->assertJsonPath('data.webmentions.replies.0.content', 'Great post!');
    }

    public function test_post_list_does_not_include_webmentions(): void
    {
        $this->webmention();

        $this->getJson('/api/posts')
            ->assertOk()
            ->assertJsonMissingPath('data.0.webmentions');
    }
}
