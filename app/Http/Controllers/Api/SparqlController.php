<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SparqlClient;
use App\Services\SparqlQueries;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SparqlController extends Controller
{
    /**
     * Results are cached for an hour (Wikidata answers change slowly) and
     * invalidated as soon as sparql:load replaces the blog graph.
     */
    private const CACHE_SECONDS = 3600;

    public function index(SparqlQueries $queries): JsonResponse
    {
        return response()->json([
            'data' => collect($queries->all())
                ->map(fn (array $query, string $name) => [
                    'name' => $name,
                    'title' => $query['title'],
                    'query' => $query['query'],
                ])
                ->values(),
        ]);
    }

    public function show(string $name, SparqlQueries $queries, SparqlClient $sparql): JsonResponse
    {
        $query = $queries->find($name);

        if (! $query) {
            return response()->json(['error' => 'Unknown query.'], 404);
        }

        $cacheKey = implode(':', ['sparql', $sparql->dataVersion(), $name, md5($query['query'])]);

        try {
            // Exceptions are not cached, so a failed query is retried on the next request.
            $result = Cache::remember(
                $cacheKey,
                self::CACHE_SECONDS,
                fn () => $sparql->select($query['query']),
            );
        } catch (ConnectionException $e) {
            Log::warning('SPARQL endpoint unreachable', ['query' => $name, 'error' => $e->getMessage()]);

            return response()->json(['error' => 'The SPARQL endpoint is not responding.'], 503);
        } catch (RequestException $e) {
            Log::warning('SPARQL query failed', ['query' => $name, 'status' => $e->response->status()]);

            return response()->json(['error' => 'The SPARQL endpoint returned an error.'], 502);
        }

        return response()->json([
            'name' => $name,
            'title' => $query['title'],
            'query' => $query['query'],
            'vars' => $result['vars'],
            'rows' => $result['rows'],
            'count' => count($result['rows']),
        ]);
    }
}
