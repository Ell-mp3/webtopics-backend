<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use Database\Seeders\CategorySeeder;
use Database\Seeders\PlaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use SimpleXMLElement;
use Tests\TestCase;

class RssFeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategorySeeder::class, PlaceSeeder::class]);
    }

    private function feed(string $uri): SimpleXMLElement
    {
        $response = $this->get($uri);

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/rss+xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'The feed is not valid XML');

        return $xml;
    }

    public function test_every_item_has_the_required_fields(): void
    {
        Post::factory()->count(12)->create();

        $xml = $this->feed('/feed.xml');
        $items = $xml->channel->item;

        $this->assertGreaterThanOrEqual(10, count($items));

        $guids = [];
        foreach ($items as $item) {
            $this->assertNotEmpty((string) $item->title, 'title is missing');
            $this->assertNotFalse(filter_var((string) $item->link, FILTER_VALIDATE_URL), 'link is not a valid URL');
            $this->assertNotEmpty((string) $item->guid, 'guid is missing');

            $date = Carbon::createFromFormat(DATE_RSS, (string) $item->pubDate);
            $this->assertNotFalse($date, 'pubDate is not RFC 822: '.$item->pubDate);

            $guids[] = (string) $item->guid;
        }

        $this->assertSameSize($guids, array_unique($guids), 'guids are not unique');
    }

    public function test_items_are_newest_first_and_drafts_are_excluded(): void
    {
        Post::factory()->count(5)->create();
        $draft = Post::factory()->draft()->create(['title' => 'Secret draft']);

        $xml = $this->feed('/feed.xml');

        $dates = [];
        foreach ($xml->channel->item as $item) {
            $this->assertNotSame($draft->title, (string) $item->title);
            $dates[] = Carbon::createFromFormat(DATE_RSS, (string) $item->pubDate)->timestamp;
        }

        $sorted = $dates;
        rsort($sorted);
        $this->assertSame($sorted, $dates, 'Items are not sorted newest first');
    }

    public function test_category_feed_only_contains_that_category(): void
    {
        [$a, $b] = Category::take(2)->get();
        Post::factory()->count(3)->create(['category_id' => $a->id]);
        Post::factory()->count(3)->create(['category_id' => $b->id]);

        $xml = $this->feed("/categories/{$a->slug}/feed.xml");

        $this->assertCount(3, $xml->channel->item);
        foreach ($xml->channel->item as $item) {
            $this->assertSame($a->name, (string) $item->category);
        }
    }

    public function test_unknown_category_gives_404(): void
    {
        $this->get('/categories/does-not-exist/feed.xml')->assertNotFound();
    }
}
