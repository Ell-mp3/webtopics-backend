<?php

namespace App\Console\Commands;

use App\Services\SparqlClient;
use App\Services\TurtleExporter;
use Illuminate\Console\Command;

class SparqlLoadCommand extends Command
{
    protected $signature = 'sparql:load';

    protected $description = 'Load the blog as RDF into Fuseki (replaces the named graph <APP_URL/data/blog.ttl>)';

    public function handle(TurtleExporter $exporter, SparqlClient $sparql): int
    {
        // Same graph name as the one select() sends as default-graph-uri.
        $graph = $sparql->graph();

        $sparql->replaceGraph($graph, $exporter->export());

        // select() makes this graph the default graph (and the dataset has no named
        // graphs), so count in the default graph. GRAPH <...> here always gave 0.
        $rows = $sparql->select('SELECT (COUNT(*) AS ?triples) WHERE { ?s ?p ?o }')['rows'];
        $count = $rows[0]['triples'] ?? '?';

        if ($count === '0') {
            $this->error("Fuseki accepted the upload, but graph <{$graph}> is empty.");

            return self::FAILURE;
        }

        $this->info("Loaded into Fuseki: {$count} triples (graph <{$graph}>).");

        return self::SUCCESS;
    }
}
