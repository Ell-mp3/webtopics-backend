<?php

namespace Tests\Feature;

use App\Jobs\DeliverActivity;
use App\Jobs\DeliverToFollowers;
use App\Models\Follower;
use App\Models\Post;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityPubDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
    }

    public function test_publishing_a_new_post_delivers_a_create(): void
    {
        Post::factory()->create();

        Queue::assertPushed(DeliverToFollowers::class, fn ($job) => $job->type === 'Create');
    }

    public function test_drafts_are_not_delivered_until_published(): void
    {
        $draft = Post::factory()->draft()->create();
        Queue::assertNotPushed(DeliverToFollowers::class);

        $draft->fresh()->update(['status' => 'published']);
        Queue::assertPushed(DeliverToFollowers::class, fn ($job) => $job->type === 'Create'
            && $job->post->is($draft));
    }

    public function test_editing_a_published_post_delivers_an_update(): void
    {
        $post = Post::factory()->create();

        $post->fresh()->update(['content_md' => 'Aangepaste tekst']);

        Queue::assertPushed(DeliverToFollowers::class, fn ($job) => $job->type === 'Update');
    }

    public function test_future_posts_are_not_delivered(): void
    {
        Post::factory()->create(['published_at' => now()->addDay()]);

        Queue::assertNotPushed(DeliverToFollowers::class);
    }

    public function test_one_delivery_per_unique_inbox(): void
    {
        Follower::create(['actor_url' => 'https://a.example/users/1', 'inbox_url' => 'https://a.example/users/1/inbox', 'shared_inbox_url' => 'https://a.example/inbox']);
        Follower::create(['actor_url' => 'https://a.example/users/2', 'inbox_url' => 'https://a.example/users/2/inbox', 'shared_inbox_url' => 'https://a.example/inbox']);
        Follower::create(['actor_url' => 'https://b.example/users/3', 'inbox_url' => 'https://b.example/users/3/inbox']);

        $post = Post::factory()->create();
        (new DeliverToFollowers($post, 'Create'))->handle();

        Queue::assertPushedTimes(DeliverActivity::class, 2);
        Queue::assertPushed(DeliverActivity::class, fn ($job) => $job->inbox === 'https://a.example/inbox'
            && $job->activity['type'] === 'Create'
            && $job->activity['object']['id'] === $post->machineUrl());
        Queue::assertPushed(DeliverActivity::class, fn ($job) => $job->inbox === 'https://b.example/users/3/inbox');
    }

    public function test_delivery_is_a_signed_post(): void
    {
        Storage::fake('local');
        $this->artisan('ap:keys')->assertSuccessful();
        Http::preventStrayRequests();
        Http::fake(['https://a.example/inbox' => Http::response('', 202)]);

        (new DeliverActivity('https://a.example/inbox', ['type' => 'Create']))->handle();

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://a.example/inbox'
            && $request->hasHeader('Signature')
            && $request->hasHeader('Digest')
            && $request['type'] === 'Create');
    }
}
