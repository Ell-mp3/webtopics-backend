<?php

namespace App\Services;

use App\Exceptions\InvalidSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

        $signed = [];
        foreach ($names as $name) {
            if ($name === '(request-target)') {
                $signed[$name] = strtolower($request->method()).' '.$request->getRequestUri();

                continue;
            }

            $value = $request->header($name);
            if ($value === null) {
                throw new InvalidSignature("Signed header {$name} is missing.");
            }
            $signed[$name] = $value;
        }

        $string = self::signingString($signed);
        $signature = base64_decode($params['signature'], true) ?: '';

        $key = RemoteActors::publicKey($params['keyId']);
        if (openssl_verify($string, $signature, $key['pem'], OPENSSL_ALGO_SHA256) !== 1) {
            $key = RemoteActors::publicKey($params['keyId'], fresh: true);

            if (openssl_verify($string, $signature, $key['pem'], OPENSSL_ALGO_SHA256) !== 1) {
                throw new InvalidSignature('Signature does not match.');
            }
        }

        return $key['owner'];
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
