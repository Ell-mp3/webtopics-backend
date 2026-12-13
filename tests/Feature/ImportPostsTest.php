<?php

namespace Tests\Feature;

use App\Jobs\SendWebmentions;
use App\Models\Category;
use App\Models\Place;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ImportPostsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();

        Category::forceCreate(['name' => 'Reizen', 'slug' => 'reizen']);
        Place::forceCreate(['name' => 'Brugge', 'lat' => 51.209348, 'lng' => 3.2247, 'wikidata_id' => 'Q12994']);

        $this->dir = storage_path('framework/testing/posts-'.uniqid());
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function writePost(string $filename, string $frontMatter, string $body = 'Een **mooie** dag.'): void
    {
        File::put("{$this->dir}/{$filename}", "---\n{$frontMatter}\n---\n\n{$body}\n");
    }

    public function test_imports_a_post_with_category_place_and_local_date(): void
    {
        $this->writePost('2026-12-20-weekend-in-brugge.md', <<<'YAML'
            title: Weekend in Brugge
            category: reizen
            place: Brugge
            summary: Fietsen langs de reien.
            published_at: "2026-12-20 10:00"
            YAML);

        $this->artisan('posts:import', ['path' => $this->dir])
            ->expectsOutputToContain('1 created')
            ->assertExitCode(0);

        $post = Post::sole();
        $this->assertSame('weekend-in-brugge', $post->slug);
        $this->assertSame('Brugge', $post->place->name);
        $this->assertSame('reizen', $post->category->slug);
        $this->assertStringContainsString('<strong>mooie</strong>', $post->content_html);
        $this->assertSame('2026-12-20 09:00:00', $post->published_at->utc()->format('Y-m-d H:i:s'));
        Bus::assertDispatched(SendWebmentions::class);
    }

    public function test_running_twice_changes_nothing_the_second_time(): void
    {
        $this->writePost('hallo.md', "title: Hallo\ncategory: reizen");

        $this->artisan('posts:import', ['path' => $this->dir])->assertExitCode(0);
        $this->artisan('posts:import', ['path' => $this->dir])
            ->expectsOutputToContain('0 created, 0 updated, 1 unchanged')
            ->assertExitCode(0);

        $this->assertSame(1, Post::count());
        Bus::assertDispatchedTimes(SendWebmentions::class, 1);
    }

    public function test_a_post_without_date_keeps_its_first_publish_date(): void
    {
        $this->writePost('hallo.md', "title: Hallo\ncategory: reizen");
        $this->artisan('posts:import', ['path' => $this->dir]);
        $first = Post::sole()->published_at;

        $this->travel(2)->days();
        $this->artisan('posts:import', ['path' => $this->dir]);

        $this->assertTrue($first->equalTo(Post::sole()->published_at));
    }

    public function test_an_invalid_file_stops_the_whole_import(): void
    {
        $this->writePost('goed.md', "title: Goed\ncategory: reizen");
        $this->writePost('fout.md', "title: Fout\ncategory: bestaat-niet");

        $this->artisan('posts:import', ['path' => $this->dir])
            ->expectsOutputToContain("fout.md: unknown category 'bestaat-niet'")
            ->assertExitCode(1);

        $this->assertSame(0, Post::count());
    }

    public function test_dry_run_saves_nothing(): void
    {
        $this->writePost('hallo.md', "title: Hallo\ncategory: reizen");

        $this->artisan('posts:import', ['path' => $this->dir, '--dry-run' => true])
            ->expectsOutputToContain('[dry run] 1 created')
            ->assertExitCode(0);

        $this->assertSame(0, Post::count());
    }

    public function test_drafts_have_no_publish_date(): void
    {
        $this->writePost('concept.md', "title: Concept\ncategory: reizen\nstatus: draft\npublished_at: \"2026-12-20 10:00\"");

        $this->artisan('posts:import', ['path' => $this->dir])->assertExitCode(0);

        $post = Post::sole();
        $this->assertSame('draft', $post->status);
        $this->assertNull($post->published_at);
    }
}
