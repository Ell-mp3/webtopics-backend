<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Place;
use App\Models\Post;

class TurtleExporter
{
    /**
     * Language of the blog content (posts, categories, place descriptions).
     */
    private const LANGUAGE = 'en';

    public function export(): string
    {
        $out = [
            '@prefix : <'.url('/data/blog.ttl').'#> .',
            '@prefix schema: <http://schema.org/> .',
            '@prefix foaf: <http://xmlns.com/foaf/0.1/> .',
            '@prefix skos: <http://www.w3.org/2004/02/skos/core#> .',
            '@prefix geo: <http://www.w3.org/2003/01/geo/wgs84_pos#> .',
            '@prefix owl: <http://www.w3.org/2002/07/owl#> .',
            '@prefix xsd: <http://www.w3.org/2001/XMLSchema#> .',
            '',
        ];

        $frontend = self::iri(config('blog.frontend_url'));

        $out[] = self::block(':blog', [
            'a' => ['schema:Blog'],
            'schema:name' => [self::literal(config('app.name'))],
            'schema:url' => [$frontend],
            'schema:inLanguage' => [self::literal(self::LANGUAGE)],
            'schema:author' => [':emma'],
        ]);

        $out[] = self::block(':emma', [
            'a' => ['foaf:Person', 'schema:Person'],
            'foaf:name' => [self::literal(config('blog.author.name'))],
            'schema:name' => [self::literal(config('blog.author.name'))],
            'foaf:homepage' => [$frontend],
        ]);

        $out[] = self::block(':categories', [
            'a' => ['skos:ConceptScheme'],
            'skos:prefLabel' => [
                self::literal('Categories', 'en'),
                self::literal('Categorieën', 'nl'),
            ],
        ]);

        foreach (Category::orderBy('name')->get() as $category) {
            $out[] = self::block(':category-'.$category->slug, [
                'a' => ['skos:Concept'],
                'skos:prefLabel' => [self::literal($category->name, self::LANGUAGE)],
                'skos:inScheme' => [':categories'],
            ]);
        }

        foreach (Place::orderBy('id')->get() as $place) {
            $out[] = self::block(':place-'.$place->id, [
                'a' => ['schema:Place'],
                'schema:name' => [self::literal($place->name)],
                'schema:description' => [self::literal($place->description, self::LANGUAGE)],
                'geo:lat' => [$place->lat !== null ? self::typed((string) $place->lat, 'decimal') : null],
                'geo:long' => [$place->lng !== null ? self::typed((string) $place->lng, 'decimal') : null],
                'owl:sameAs' => [self::iri($place->wikidataUri())],
            ]);
        }

        $posts = Post::published()->with(['category', 'place'])->latest('published_at')->get();

        foreach ($posts as $post) {
            $out[] = self::block(self::iri($post->machineUrl()), [
                'a' => ['schema:BlogPosting'],
                'schema:headline' => [self::literal($post->title, self::LANGUAGE)],
                'schema:description' => [self::literal($post->summary, self::LANGUAGE)],
                'schema:datePublished' => [self::typed($post->published_at->toIso8601String(), 'dateTime')],
                'schema:url' => [self::iri($post->frontendUrl())],
                'schema:image' => [self::iri($post->imageUrl())],
                'schema:author' => [':emma'],
                'schema:isPartOf' => [':blog'],
                'schema:about' => [$post->category ? ':category-'.$post->category->slug : null],
                'schema:contentLocation' => [$post->place_id ? ':place-'.$post->place_id : null],
            ]);
        }

        return implode("\n", $out);
    }

    private static function block(string $subject, array $predicates): string
    {
        $lines = [];

        foreach ($predicates as $predicate => $objects) {
            $objects = array_values(array_filter($objects, fn ($object) => $object !== null));

            if ($objects) {
                $lines[] = "    {$predicate} ".implode(', ', $objects);
            }
        }

        return $subject."\n".implode(" ;\n", $lines)." .\n";
    }

    private static function iri(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        $escaped = strtr($url, [
            '<' => '%3C', '>' => '%3E', '"' => '%22', ' ' => '%20', '{' => '%7B',
            '}' => '%7D', '|' => '%7C', '\\' => '%5C', '^' => '%5E', '`' => '%60',
        ]);

        return '<'.$escaped.'>';
    }

    private static function literal(?string $text, ?string $language = null): ?string
    {
        if (blank($text)) {
            return null;
        }

        $escaped = strtr($text, [
            '\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t',
        ]);

        return '"'.$escaped.'"'.($language ? '@'.$language : '');
    }

    private static function typed(string $value, string $xsdType): string
    {
        return '"'.$value.'"^^xsd:'.$xsdType;
    }
}
