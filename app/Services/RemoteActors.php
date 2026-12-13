<?php

namespace App\Services;

use App\Exceptions\InvalidSignature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class RemoteActors
{
    public static function get(string $url, bool $fresh = false): array
    {
        $url = strtok($url, '#');
        $cacheKey = 'ap:remote:'.sha1($url);

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addDay(), function () use ($url) {
            $response = Http::withHeaders(HttpSignature::sign('GET', $url) + [
                    'Accept' => 'application/activity+json',
                ])->timeout(10)->get($url);

            if (! $response->successful() || ! is_array($response->json())) {
                throw new RuntimeException("Could not fetch {$url} (HTTP {$response->status()}).");
            }

            return $response->json();
        });
    }

    /**
     * The public key behind a keyId, plus the actor that owns it.
     *
     * @return array{pem: string, owner: string}
     */
    public static function publicKey(string $keyId, bool $fresh = false): array
    {
        try {
            $document = self::get($keyId, $fresh);
        } catch (Throwable $e) {
            throw new InvalidSignature('Could not fetch the signing key: '.$e->getMessage());
        }

        $key = $document['publicKey'] ?? $document;
        $pem = $key['publicKeyPem'] ?? null;
        $owner = $key['owner'] ?? $document['id'] ?? null;

        if (! is_string($pem) || ! is_string($owner)) {
            throw new InvalidSignature("No public key found at {$keyId}.");
        }

        if (parse_url($owner, PHP_URL_HOST) !== parse_url($keyId, PHP_URL_HOST)) {
            throw new InvalidSignature('Key owner is on a different host than the key.');
        }

        return ['pem' => $pem, 'owner' => $owner];
    }
}
