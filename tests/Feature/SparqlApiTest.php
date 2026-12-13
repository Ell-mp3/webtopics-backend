<?php

namespace Tests\Feature;

use App\Services\SparqlQueries;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SparqlApiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['sparql.endpoint' => 'http://fuseki.test:3030/ds']);
        Http::preventStrayRequests();
    }

    public function test_lists_the_stored_queries(): void
    {
        $this->getJson('/api/sparql/queries')
            ->assertOk()
            ->assertJsonCount(count(app(SparqlQueries::class)->all()), 'data')
            ->assertJsonPath('data.0.name', '01-recent-posts')
            ->assertJsonPath('data.0.title', 'De 10 nieuwste posts');
    }

    public function test_runs_a_query_and_returns_rows(): void
    {
        Http::fake([
            'fuseki.test:3030/ds/sparql' => Http::response([
                'head' => ['vars' => ['category', 'posts']],
                'results' => ['bindings' => [
                    ['category' => ['type' => 'literal', 'value' => 'Technologie'], 'posts' => ['type' => 'literal', 'value' => '7']],
                    ['category' => ['type' => 'literal', 'value' => 'Reizen'], 'posts' => ['type' => 'literal', 'value' => '5']],
                ]],
            ]),
        ]);

        $this->getJson('/api/sparql/queries/02-posts-per-category')
            ->assertOk()
            ->assertJsonPath('vars', ['category', 'posts'])
            ->assertJsonPath('count', 2)
            ->assertJsonPath('rows.0', ['category' => 'Technologie', 'posts' => '7']);

        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'http://fuseki.test:3030/ds/sparql'
            && str_contains($request['query'], 'PREFIX schema:')
            && str_contains($request['query'], 'GROUP BY ?category'));
    }

    public function test_endpoint_down_gives_503_with_error(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->getJson('/api/sparql/queries/01-recent-posts')
            ->assertStatus(503)
            ->assertJsonPath('error', 'The SPARQL endpoint is not responding.');
    }

    public function test_query_error_gives_502(): void
    {
        Http::fake(['*' => Http::response('Parse error', 400)]);

        $this->getJson('/api/sparql/queries/01-recent-posts')->assertStatus(502);
    }

    public function test_unknown_query_gives_404(): void
    {
        $this->getJson('/api/sparql/queries/99-does-not-exist')->assertNotFound();
        $this->get('/api/sparql/queries/..%2F..%2F.env')->assertNotFound();
    }

    public function test_stored_queries_cover_the_goals(): void
    {
        $queries = collect(app(SparqlQueries::class)->all())
            ->map(fn (array $q) => preg_replace('/^PREFIX .*$/m', '', $q['query']));

        $count = fn (string $pattern) => $queries->filter(fn ($q) => preg_match($pattern, $q))->count();

        $this->assertGreaterThanOrEqual(10, $queries->count());
        $this->assertGreaterThanOrEqual(1, $count('/\bFILTER\b/'));
        $this->assertGreaterThanOrEqual(1, $count('/\bOPTIONAL\b/'));
        $this->assertGreaterThanOrEqual(1, $count('/\bORDER BY\b/'));
        $this->assertGreaterThanOrEqual(3, $count('/\bGROUP BY\b/'));
        $this->assertGreaterThanOrEqual(3, $count('/\bCOUNT\(/'));
        $this->assertGreaterThanOrEqual(3, $count('/\b\w+:\w+\/\w+:\w+/')); // property path a:b/c:d
        $this->assertGreaterThanOrEqual(1, $count('/SERVICE <https:\/\/query\.wikidata\.org\/sparql>/'));
    }
}
