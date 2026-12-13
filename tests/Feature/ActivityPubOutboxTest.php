<?php

namespace Tests\Feature;

use App\Models\Post;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ActivityPubOutboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
    }

    public function test_outbox_lists_published_posts_as_create_note_newest_first(): void
    {
        Post::factory()->count(6)->create();
        Post::factory()->draft()->create();

        $response = $this->get('/ap/outbox')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/activity+json')
            ->assertJsonPath('type', 'OrderedCollection')
            ->assertJsonPath('totalItems', 6)
            ->assertJsonCount(6, 'orderedItems')
            ->assertJsonPath('orderedItems.0.type', 'Create')
            ->assertJsonPath('orderedItems.0.actor', url('/ap/actor'))
            ->assertJsonPath('orderedItems.0.object.type', 'Note')
            ->assertJsonPath('orderedItems.0.object.to', ['https://www.w3.org/ns/activitystreams#Public']);

        $published = collect($response->json('orderedItems'))->pluck('published')->all();
        $sorted = $published;
        rsort($sorted);
        $this->assertSame($sorted, $published);
    }

    public function test_post_url_returns_note_for_activity_json(): void
    {
        $post = Post::factory()->create();

        $this->get('/posts/'.$post->slug, ['Accept' => 'application/activity+json'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/activity+json')
            ->assertHeader('Vary', 'Accept')
            ->assertJsonPath('id', $post->machineUrl())
            ->assertJsonPath('type', 'Note')
            ->assertJsonPath('attributedTo', url('/ap/actor'))
            ->assertJsonPath('url', $post->frontendUrl())
            ->assertJsonPath('content', fn ($content) => str_contains($content, e($post->title)));
    }

    public function test_post_url_returns_note_for_ld_json_with_profile(): void
    {
        $post = Post::factory()->create();

        $this->get('/posts/'.$post->slug, [
            'Accept' => 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"',
        ])
            ->assertOk()
            ->assertJsonPath('type', 'Note');
    }

    public function test_post_url_still_returns_html_for_browsers(): void
    {
        $post = Post::factory()->create();

        $this->get('/posts/'.$post->slug, ['Accept' => 'text/html'])
            ->assertOk()
            ->assertViewIs('posts.show')
            ->assertHeader('Vary', 'Accept');
    }

    public function test_draft_is_not_available_as_note(): void
    {
        $post = Post::factory()->draft()->create();

        $this->get('/posts/'.$post->slug, ['Accept' => 'application/activity+json'])
            ->assertNotFound();
    }
}
