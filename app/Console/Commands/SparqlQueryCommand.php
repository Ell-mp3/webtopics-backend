<?php

namespace App\Console\Commands;

use App\Services\SparqlClient;
use App\Services\SparqlQueries;
use Illuminate\Console\Command;

class SparqlQueryCommand extends Command
{
    protected $signature = 'sparql:query {name? : e.g. 02-posts-per-category} {--all : Run every query}';

    protected $description = 'Run a stored SPARQL query against Fuseki and print the result';

    public function handle(SparqlQueries $queries, SparqlClient $sparql): int
    {
        $all = $queries->all();
        $names = $this->option('all') ? array_keys($all) : array_filter([$this->argument('name')]);

        if (! $names) {
            $this->table(['name', 'title'], collect($all)->map(fn ($q, $name) => [$name, $q['title']])->values());

            return self::SUCCESS;
        }

        foreach ($names as $name) {
            $query = $all[$name] ?? null;

            if (! $query) {
                $this->error("Unknown query {$name}.");

                return self::FAILURE;
            }

            $result = $sparql->select($query['query']);

            $this->newLine();
            $this->info("{$name}: {$query['title']} (".count($result['rows']).' rows)');
            $this->table(
                $result['vars'],
                array_map(fn ($row) => array_map(fn ($var) => $row[$var] ?? '', $result['vars']), $result['rows']),
            );
        }

        return self::SUCCESS;
    }
}
