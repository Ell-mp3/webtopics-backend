<?php

namespace Tests\Feature;

use App\Jobs\AcceptFollow;
use App\Models\Follower;
use App\Services\HttpSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ActivityPubInboxTest extends TestCase
{
    use RefreshDatabase;

    private const ACTOR = 'https://mastodon.example/users/alice';

    private string $privateKey;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->artisan('ap:keys')->assertSuccessful();
        Queue::fake();

        $this->privateKey = $this->newPrivateKey($publicKey);

        Http::preventStrayRequests();
        Http::fake([
            self::ACTOR => Http::response([
                '@context' => 'https://www.w3.org/ns/activitystreams',
                'id' => self::ACTOR,
                'type' => 'Person',
                'inbox' => self::ACTOR.'/inbox',
                'endpoints' => ['sharedInbox' => 'https://mastodon.example/inbox'],
                'publicKey' => [
                    'id' => self::ACTOR.'#main-key',
                    'owner' => self::ACTOR,
                    'publicKeyPem' => $publicKey,
                ],
            ]),
            self::ACTOR.'/inbox' => Http::response('', 202),
        ]);
    }

    public function test_signed_follow_is_stored_and_accepted(): void
    {
        $this->sendToInbox($this->follow())->assertStatus(202);

        $this->assertDatabaseHas('followers', [
            'actor_url' => self::ACTOR,
            'inbox_url' => self::ACTOR.'/inbox',
            'shared_inbox_url' => 'https://mastodon.example/inbox',
        ]);
        Queue::assertPushed(AcceptFollow::class);
        $this->assertDatabaseHas('ap_activities', [
            'type' => 'Follow',
            'signature_valid' => true,
            'status' => 'processed',
        ]);
    }

    public function test_unsigned_request_is_rejected_and_logged(): void
    {
        $this->call('POST', '/ap/inbox', [], [], [], ['CONTENT_TYPE' => 'application/activity+json'], json_encode($this->follow()))
            ->assertStatus(401);

        $this->assertDatabaseCount('followers', 0);
        $this->assertDatabaseHas('ap_activities', [
            'signature_valid' => false,
            'status' => 'rejected',
            'error' => 'Missing Signature header.',
        ]);
    }

    public function test_changed_body_is_rejected(): void
    {
        $tampered = json_encode(['type' => 'Follow', 'actor' => self::ACTOR, 'object' => 'https://elsewhere.example/actor']);

        $this->sendToInbox($this->follow(), sentBody: $tampered)
            ->assertStatus(401)
            ->assertJsonPath('error', 'Digest does not match the body.');
    }

    public function test_signature_from_another_key_is_rejected(): void
    {
        $this->sendToInbox($this->follow(), privateKey: $this->newPrivateKey())
            ->assertStatus(401)
            ->assertJsonPath('error', 'Signature does not match.');

        $this->assertDatabaseCount('followers', 0);
    }

    public function test_old_date_is_rejected(): void
    {
        $this->sendToInbox($this->follow(), headers: ['Date' => gmdate('D, d M Y H:i:s \G\M\T', time() - 7200)])
            ->assertStatus(401)
            ->assertJsonPath('error', 'Date header is missing, too old or in the future.');
    }

    public function test_actor_must_match_the_signer(): void
    {
        $follow = ['actor' => 'https://other.example/users/mallory'] + $this->follow();

        $this->sendToInbox($follow)->assertStatus(401);
        $this->assertDatabaseCount('followers', 0);
    }

    public function test_undo_follow_removes_the_follower(): void
    {
        $this->sendToInbox($this->follow())->assertStatus(202);
        $this->assertDatabaseCount('followers', 1);

        $this->sendToInbox([
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => 'https://mastodon.example/undo/1',
            'type' => 'Undo',
            'actor' => self::ACTOR,
            'object' => $this->follow(),
        ])->assertStatus(202);

        $this->assertDatabaseCount('followers', 0);
    }

    public function test_accept_job_sends_a_signed_accept(): void
    {
        $follower = Follower::create([
            'actor_url' => self::ACTOR,
            'inbox_url' => self::ACTOR.'/inbox',
        ]);

        (new AcceptFollow($follower, $this->follow()))->handle();

        Http::assertSent(fn (ClientRequest $request) => $request->url() === self::ACTOR.'/inbox'
            && $request->method() === 'POST'
            && $request->hasHeader('Signature')
            && $request->hasHeader('Digest')
            && $request['type'] === 'Accept'
            && $request['actor'] === url('/ap/actor')
            && $request['object']['type'] === 'Follow');
    }

    public function test_followers_collection_counts_followers(): void
    {
        Follower::create(['actor_url' => self::ACTOR, 'inbox_url' => self::ACTOR.'/inbox']);

        $this->get('/ap/followers')
            ->assertOk()
            ->assertJsonPath('type', 'OrderedCollection')
            ->assertJsonPath('totalItems', 1)
            ->assertJsonPath('orderedItems.0', self::ACTOR);
    }

    private function follow(): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => 'https://mastodon.example/follows/1',
            'type' => 'Follow',
            'actor' => self::ACTOR,
            'object' => url('/ap/actor'),
        ];
    }

    private function sendToInbox(array $activity, ?string $privateKey = null, ?string $sentBody = null, array $headers = []): TestResponse
    {
        $body = json_encode($activity, JSON_UNESCAPED_SLASHES);

        $signed = HttpSignature::sign('POST', url('/ap/inbox'), $body, self::ACTOR.'#main-key', $privateKey ?? $this->privateKey);
        $all = array_merge($signed, ['Content-Type' => 'application/activity+json'], $headers);

        return $this->call('POST', '/ap/inbox', [], [], [], $this->transformHeadersToServerVars($all), $sentBody ?? $body);
    }

    private function newPrivateKey(?string &$publicKey = null): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        $publicKey = openssl_pkey_get_details($key)['key'];

        return $private;
    }
}
