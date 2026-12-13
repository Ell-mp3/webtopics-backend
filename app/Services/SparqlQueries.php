<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class SparqlQueries
{
    /** @return array<string, array{title: string, query: string}> */
    public function all(): array
    {
        $prefixes = File::get(resource_path('sparql/_prefixes.rq'));

        return collect(File::glob(resource_path('sparql/[0-9]*.rq')))
            ->sort()
            ->mapWithKeys(function (string $path) use ($prefixes) {
                $body = File::get($path);
                $title = preg_match('/^#\s*(.+)$/m', $body, $m) ? trim($m[1]) : basename($path);

                return [basename($path, '.rq') => [
                    'title' => $title,
                    'query' => $prefixes."\n".$body,
                ]];
            })
            ->all();
    }

    /** @return array{title: string, query: string}|null */
    public function find(string $name): ?array
    {
        return $this->all()[$name] ?? null;
    }
}
