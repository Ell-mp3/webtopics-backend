<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityPubDiscoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'blog.activitypub.username' => 'blog',
            'blog.activitypub.domain' => 'emma.the-hivemind.be',
        ]);

        $this->artisan('ap:keys')->assertSuccessful();
    }

    public function test_webfinger_points_to_the_actor(): void
    {
        $this->get('/.well-known/webfinger?resource=acct:blog@emma.the-hivemind.be')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/jrd+json')
            ->assertJsonPath('subject', 'acct:blog@emma.the-hivemind.be')
            ->assertJsonFragment([
                'rel' => 'self',
                'type' => 'application/activity+json',
                'href' => url('/ap/actor'),
            ]);
    }

    public function test_webfinger_accepts_the_actor_url_as_resource(): void
    {
        $this->get('/.well-known/webfinger?resource='.urlencode(url('/ap/actor')))
            ->assertOk()
            ->assertJsonPath('subject', 'acct:blog@emma.the-hivemind.be');
    }

    public function test_webfinger_unknown_account_gives_404(): void
    {
        $this->get('/.well-known/webfinger?resource=acct:someone@emma.the-hivemind.be')
            ->assertNotFound();
    }

    public function test_webfinger_without_resource_gives_400(): void
    {
        $this->get('/.well-known/webfinger')->assertStatus(400);
    }

    public function test_actor_has_inbox_outbox_and_public_key(): void
    {
        $actor = url('/ap/actor');

        $this->get('/ap/actor')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/activity+json')
            ->assertJsonPath('id', $actor)
            ->assertJsonPath('type', 'Person')
            ->assertJsonPath('preferredUsername', 'blog')
            ->assertJsonPath('inbox', url('/ap/inbox'))
            ->assertJsonPath('outbox', url('/ap/outbox'))
            ->assertJsonPath('publicKey.id', $actor.'#main-key')
            ->assertJsonPath('publicKey.owner', $actor)
            ->assertJsonPath('publicKey.publicKeyPem', fn ($pem) => str_starts_with($pem, '-----BEGIN PUBLIC KEY-----'));
    }

    public function test_keys_are_not_overwritten_without_force(): void
    {
        $before = Storage::disk('local')->get('activitypub/private.pem');

        $this->artisan('ap:keys')->assertFailed();
        $this->assertSame($before, Storage::disk('local')->get('activitypub/private.pem'));

        $this->artisan('ap:keys --force')->assertSuccessful();
        $this->assertNotSame($before, Storage::disk('local')->get('activitypub/private.pem'));
    }
}
