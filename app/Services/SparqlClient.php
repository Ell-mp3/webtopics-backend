<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class SparqlClient
{
    private const VERSION_KEY = 'sparql:data-version';

    /**
     * Runs a SELECT query against the blog graph.
     *
     * The blog graph is sent as default-graph-uri, so inside a query the blog data
     * is the default graph: use plain { ?s ?p ?o }, not GRAPH <...> { ... }
     * (the dataset then has no named graphs).
     *
     * @return array{vars: string[], rows: array<int, array<string, string>>}
     */
    public function select(string $query): array
    {
        $json = Http::asForm()
            ->accept('application/sparql-results+json')
            ->timeout($this->timeout())
            ->post($this->endpoint().'/sparql', [
                'query' => $query,
                'default-graph-uri' => $this->graph(),
            ])
            ->throw()
            ->json();

        return [
            'vars' => $json['head']['vars'] ?? [],
            'rows' => collect($json['results']['bindings'] ?? [])
                ->map(fn (array $binding) => collect($binding)->map(fn (array $term) => $term['value'])->all())
                ->all(),
        ];
    }

    public function replaceGraph(string $graph, string $turtle): void
    {
        Http::withBasicAuth(config('sparql.username'), (string) config('sparql.password'))
            ->withBody($turtle, 'text/turtle; charset=utf-8')
            ->timeout(60)
            ->put($this->endpoint().'/data?graph='.urlencode($graph))
            ->throw();

        // New data: cached query results are stale from now on.
        Cache::forever(self::VERSION_KEY, now()->getTimestamp());
    }

    /**
     * Changes every time the graph is replaced; part of the result cache key.
     */
    public function dataVersion(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 0);
    }

    /**
     * The named graph that sparql:load fills with the blog data.
     */
    public function graph(): string
    {
        return rtrim(config('app.url'), '/').'/data/blog.ttl';
    }

    private function endpoint(): string
    {
        return config('sparql.endpoint');
    }

    /**
     * Federated queries (SERVICE <wikidata>) can be slow. Stay below nginx's
     * default fastcgi_read_timeout (60 s) so we return a clean 503 instead of a 504.
     */
    private function timeout(): int
    {
        return (int) config('sparql.timeout', 50);
    }
}
