<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Place;
use App\Models\Post;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use EasyRdf\Graph;
use EasyRdf\Literal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TurtleExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
    }

    public function test_export_is_valid_turtle_with_at_least_20_records(): void
    {
        Post::factory()->count(20)->create();
        Post::factory()->draft()->create();

        $graph = $this->exportedGraph();

        $this->assertCount(20, $graph->allOfType('http://schema.org/BlogPosting')); // drafts excluded
        $this->assertCount(Place::count(), $graph->allOfType('http://schema.org/Place'));
        $this->assertCount(Category::count(), $graph->allOfType('http://www.w3.org/2004/02/skos/core#Concept'));
        $this->assertCount(1, $graph->allOfType('http://xmlns.com/foaf/0.1/Person'));
    }

    public function test_at_least_5_places_link_to_wikidata(): void
    {
        $graph = $this->exportedGraph();
        $linked = 0;

        foreach (Place::whereNotNull('wikidata_id')->get() as $place) {
            $sameAs = $graph->allResources(url('/data/blog.ttl').'#place-'.$place->id, 'owl:sameAs');

            $this->assertSame([$place->wikidataUri()], array_map(fn ($r) => $r->getUri(), $sameAs));
            $linked++;
        }

        $this->assertGreaterThanOrEqual(5, $linked);
    }

    public function test_post_links_to_its_category_and_place(): void
    {
        $place = Place::first();
        $category = Category::first();
        $post = Post::factory()->create(['place_id' => $place->id, 'category_id' => $category->id]);

        $graph = $this->exportedGraph();
        $base = url('/data/blog.ttl').'#';

        $this->assertSame($base.'category-'.$category->slug, $graph->get($post->machineUrl(), 'schema:about')->getUri());
        $this->assertSame($base.'place-'.$place->id, $graph->get($post->machineUrl(), 'schema:contentLocation')->getUri());
        $this->assertSame($post->frontendUrl(), $graph->get($post->machineUrl(), 'schema:url')->getUri());
    }

    public function test_post_image_is_exported(): void
    {
        $withImage = Post::factory()->create(['image' => 'cover.jpg', 'image_alt' => 'A cover']);
        $withoutImage = Post::factory()->create(['image' => null]);

        $graph = $this->exportedGraph();

        $this->assertSame($withImage->imageUrl(), $graph->get($withImage->machineUrl(), 'schema:image')->getUri());
        $this->assertNull($graph->get($withoutImage->machineUrl(), 'schema:image'));
    }

    public function test_special_characters_are_escaped(): void
    {
        $post = Post::factory()->create([
            'title' => 'A "quote", a \\ backslash',
            'summary' => "Two\nlines",
        ]);

        $turtle = $this->get('/data/blog.ttl')->assertOk()->getContent();

        $this->assertStringContainsString('"A \\"quote\\", a \\\\ backslash"@en', $turtle);
        $this->assertStringContainsString('"Two\\nlines"@en', $turtle);

        $graph = $this->exportedGraph();
        $headline = $graph->get($post->machineUrl(), 'schema:headline');

        $this->assertStringStartsWith('A "quote"', $headline->getValue());
        $this->assertSame('en', $headline->getLang());
        $this->assertSame("Two\nlines", $graph->get($post->machineUrl(), 'schema:description')->getValue());
    }

    public function test_category_scheme_has_english_and_dutch_label(): void
    {
        $graph = $this->exportedGraph();

        $labels = array_map(
            fn (Literal $label) => $label->getLang().':'.$label->getValue(),
            $graph->all(url('/data/blog.ttl').'#categories', 'skos:prefLabel'),
        );
        sort($labels);

        $this->assertSame(['en:Categories', 'nl:Categorieën'], $labels);
    }

    private function exportedGraph(): Graph
    {
        $response = $this->get('/data/blog.ttl')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/turtle; charset=UTF-8');

        $graph = new Graph;
        $graph->parse($response->getContent(), 'turtle');

        return $graph;
    }
}
