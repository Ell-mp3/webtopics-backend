<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class WebmentionSender
{
    public function send(string $source, string $target): array
    {
        try {
            $endpoint = $this->discoverEndpoint($target);
        } catch (Throwable $e) {
            return $this->result('failed', null, null, 'Target could not be fetched: '.$e->getMessage());
        }

        if ($endpoint === null) {
            return $this->result('no_endpoint', null, null, null);
        }

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->withHeaders(['User-Agent' => $this->userAgent()])
                ->post($endpoint, ['source' => $source, 'target' => $target]);
        } catch (Throwable $e) {
            return $this->result('failed', $endpoint, null, $e->getMessage());
        }

        return $this->result(
            $response->successful() ? 'sent' : 'failed',
            $endpoint,
            $response->status(),
            $response->body(),
        );
    }

    public function discoverEndpoint(string $target): ?string
    {
        $response = Http::timeout(10)
            ->withHeaders(['User-Agent' => $this->userAgent()])
            ->get($target);

        $base = (string) ($response->effectiveUri() ?? $target);

        foreach ($response->toPsrResponse()->getHeader('Link') as $header) {
            if (($href = $this->endpointFromLinkHeader($header)) !== null) {
                return $this->resolve($href, $base);
            }
        }

        if (! $response->successful()) {
            return null;
        }

        $href = $this->endpointFromHtml($response->body());

        return $href !== null ? $this->resolve($href, $base) : null;
    }

    private function endpointFromLinkHeader(string $header): ?string
    {
        preg_match_all('/<([^>]*)>\s*((?:;\s*[^;,]*)*)/', $header, $links, PREG_SET_ORDER);

        foreach ($links as [, $href, $params]) {
            if (preg_match('/rel\s*=\s*(?:"([^"]*)"|([^\s;,]+))/i', $params, $rel)) {
                $rels = preg_split('/\s+/', strtolower(trim($rel[1] !== '' ? $rel[1] : ($rel[2] ?? ''))));

                if (in_array('webmention', $rels, true)) {
                    return $href;
                }
            }
        }

        return null;
    }

    private function endpointFromHtml(string $html): ?string
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_use_internal_errors($previous);

        $nodes = (new DOMXPath($dom))->query(
            "//*[self::link or self::a][@href][contains(concat(' ', normalize-space(translate(@rel, 'WEBMNTIO', 'webmntio')), ' '), ' webmention ')]"
        );

        return $nodes->length > 0 ? $nodes->item(0)->getAttribute('href') : null;
    }

    public function resolve(string $ref, string $base): string
    {
        $base = preg_replace('/#.*$/', '', $base);
        $ref = trim($ref);

        if ($ref === '') {
            return $base;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $ref)) {
            return $ref;
        }

        $b = parse_url($base);
        $scheme = $b['scheme'] ?? 'https';
        $authority = $scheme.'://'.($b['host'] ?? '').(isset($b['port']) ? ':'.$b['port'] : '');
        $basePath = $b['path'] ?? '/';

        if (str_starts_with($ref, '//')) {
            return $scheme.':'.$ref;
        }

        if (str_starts_with($ref, '?')) {
            return $authority.$basePath.$ref;
        }

        if (str_starts_with($ref, '#')) {
            return $base;
        }

        $path = str_starts_with($ref, '/')
            ? $ref
            : preg_replace('#/[^/]*$#', '/', $basePath).$ref;

        [$path, $query] = array_pad(explode('?', $path, 2), 2, null);

        return $authority.$this->removeDotSegments($path).($query !== null ? '?'.$query : '');
    }

    private function removeDotSegments(string $path): string
    {
        $output = [];

        foreach (explode('/', $path) as $segment) {
            if ($segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if (count($output) > 1) {
                    array_pop($output);
                }
                continue;
            }
            $output[] = $segment;
        }

        $result = implode('/', $output);

        if (preg_match('#/\.\.?$#', $path)) {
            $result .= '/';
        }

        return str_starts_with($result, '/') ? $result : '/'.$result;
    }

    private function result(string $status, ?string $endpoint, ?int $httpStatus, ?string $response): array
    {
        return [
            'status' => $status,
            'endpoint' => $endpoint,
            'http_status' => $httpStatus,
            'response' => $response !== null ? Str::limit(trim(strip_tags($response)), 500) : null,
        ];
    }

    private function userAgent(): string
    {
        return 'WebTopicsBlog Webmention/1.0 (+'.config('blog.frontend_url').')';
    }
}
