<?php

namespace App\Services;

use App\Exceptions\InvalidSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class HttpSignature
{
    public const MAX_AGE = 3600;

    public static function sign(
        string $method,
        string $url,
        ?string $body = null,
        ?string $keyId = null,
        ?string $privateKeyPem = null,
    ): array {
        $keyId ??= ActivityPub::keyId();
        $privateKeyPem ??= ActivityPub::privateKeyPem();

        $parts = parse_url($url);
        $target = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');
        $host = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        $headers = [
            'Host' => $host,
            'Date' => gmdate('D, d M Y H:i:s \G\M\T'),
        ];

        if ($body !== null) {
            $headers['Digest'] = 'SHA-256='.base64_encode(hash('sha256', $body, true));
        }

        $signed = ['(request-target)' => strtolower($method).' '.$target];
        foreach ($headers as $name => $value) {
            $signed[strtolower($name)] = $value;
        }

        openssl_sign(self::signingString($signed), $signature, $privateKeyPem, OPENSSL_ALGO_SHA256);

        $headers['Signature'] = sprintf(
            'keyId="%s",algorithm="rsa-sha256",headers="%s",signature="%s"',
            $keyId,
            implode(' ', array_keys($signed)),
            base64_encode($signature),
        );

        return $headers;
    }

    /**
     * Verifies the signature of an incoming request.
     * Returns the URL of the actor that owns the signing key.
     *
     * @throws InvalidSignature
     */
    public static function verify(Request $request): string
    {
        $header = $request->header('Signature');
        if (! $header) {
            throw new InvalidSignature('Missing Signature header.');
        }

        $params = self::parseSignatureHeader($header);
        foreach (['keyId', 'headers', 'signature'] as $required) {
            if (empty($params[$required])) {
                throw new InvalidSignature("Signature header has no {$required}.");
            }
        }

        $algorithm = strtolower($params['algorithm'] ?? 'hs2019');
        if (! in_array($algorithm, ['rsa-sha256', 'hs2019'], true)) {
            throw new InvalidSignature("Unsupported algorithm {$algorithm}.");
        }

        $names = explode(' ', strtolower(trim($params['headers'])));
        foreach (['(request-target)', 'host', 'date'] as $required) {
            if (! in_array($required, $names, true)) {
                throw new InvalidSignature("Header {$required} must be signed.");
            }
        }
        if ($request->getContent() !== '' && ! in_array('digest', $names, true)) {
            throw new InvalidSignature('Header digest must be signed when there is a body.');
        }

        $date = $request->header('Date');
        try {
            $time = $date ? Carbon::parse($date) : null;
        } catch (Throwable) {
            $time = null;
        }
        if (! $time || abs(now()->getTimestamp() - $time->getTimestamp()) > self::MAX_AGE) {
            throw new InvalidSignature('Date header is missing, too old or in the future.');
        }

        if (in_array('digest', $names, true)) {
            $expected = 'SHA-256='.base64_encode(hash('sha256', $request->getContent(), true));
            if (! hash_equals($expected, (string) $request->header('Digest'))) {
                throw new InvalidSignature('Digest does not match the body.');
            }
        }

        $strings = self::candidateSigningStrings($request, $names);
        $signature = base64_decode($params['signature'], true) ?: '';

        $key = RemoteActors::publicKey($params['keyId']);
        if (! self::matchesAny($strings, $signature, $key['pem'])) {
            $key = RemoteActors::publicKey($params['keyId'], fresh: true);

            if (! self::matchesAny($strings, $signature, $key['pem'])) {
                // TEMPORARY DEBUG: remove once ActivityPub follows work on the server.
                Log::warning('HTTP signature mismatch', [
                    'keyId' => $params['keyId'],
                    'key_owner' => $key['owner'] ?? null,
                    'signed_headers' => $params['headers'],
                    'method' => $request->method(),
                    'request_uri' => $request->getRequestUri(),
                    'host_header' => $request->header('host'),
                    'app_url' => config('app.url'),
                    'candidates' => $strings,
                ]);

                throw new InvalidSignature('Signature does not match.');
            }
        }

        return $key['owner'];
    }

    /**
     * Behind nginx, Laravel sees "/ap/inbox" (and possibly an internal Host),
     * while the sender signed the public URL ("/backend/webtopics/ap/inbox").
     * So we build the signing string both ways: as Laravel sees the request,
     * and with the public path and host taken from APP_URL.
     *
     * @throws InvalidSignature
     */
    private static function candidateSigningStrings(Request $request, array $names): array
    {
        $method = strtolower($request->method());
        $uri = $request->getRequestUri();

        $targets = array_unique([$uri, self::publicPath($uri)]);
        $hosts = array_values(array_unique(array_filter([$request->header('host'), self::publicHost()])));

        $strings = [];
        foreach ($targets as $target) {
            foreach ($hosts ?: [null] as $host) {
                $signed = [];
                foreach ($names as $name) {
                    if ($name === '(request-target)') {
                        $signed[$name] = $method.' '.$target;

                        continue;
                    }

                    if ($name === 'host' && $host !== null) {
                        $signed[$name] = $host;

                        continue;
                    }

                    $value = $request->header($name);
                    if ($value === null) {
                        throw new InvalidSignature("Signed header {$name} is missing.");
                    }
                    $signed[$name] = $value;
                }

                $strings[] = self::signingString($signed);
            }
        }

        return array_values(array_unique($strings));
    }

    private static function publicPath(string $uri): string
    {
        $prefix = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');

        if ($prefix === '' || str_starts_with($uri, $prefix.'/')) {
            return $uri;
        }

        return $prefix.$uri;
    }

    private static function publicHost(): ?string
    {
        $parts = parse_url((string) config('app.url'));

        if (empty($parts['host'])) {
            return null;
        }

        return $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private static function matchesAny(array $strings, string $signature, string $pem): bool
    {
        foreach ($strings as $string) {
            if (openssl_verify($string, $signature, $pem, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function signingString(array $headers): string
    {
        return collect($headers)
            ->map(fn ($value, $name) => "{$name}: {$value}")
            ->implode("\n");
    }

    private static function parseSignatureHeader(string $header): array
    {
        preg_match_all('/(\w+)="([^"]*)"/', $header, $matches, PREG_SET_ORDER);

        return collect($matches)->mapWithKeys(fn ($m) => [$m[1] => $m[2]])->all();
    }
}
