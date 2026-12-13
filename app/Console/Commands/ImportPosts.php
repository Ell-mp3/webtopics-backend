<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Place;
use App\Models\Post;
use App\Services\ImageOptimizer;
use App\Services\PostFileParser;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ImportPosts extends Command
{
    protected $signature = 'posts:import
        {path=content/posts : Folder with .md files (relative to the project root, or absolute)}
        {--dry-run : Only check the files, change nothing}
        {--prune : Delete posts in the database that have no .md file}';

    protected $description = 'Import blog posts from Markdown files (create or update by slug)';

    public function handle(PostFileParser $parser, ImageOptimizer $optimizer): int
    {
        $path = (string) $this->argument('path');
        $dir = is_dir($path) ? $path : base_path($path);

        if (! is_dir($dir)) {
            $this->error("Folder not found: {$dir}");

            return self::FAILURE;
        }

        $files = glob(rtrim($dir, '/').'/*.md') ?: [];
        sort($files);

        if ($files === []) {
            $this->warn("No .md files in {$dir}");

            return self::SUCCESS;
        }

        $categoryList = Category::pluck('id', 'slug');
        $placeList = Place::pluck('id', 'name');
        $categories = $categoryList->mapWithKeys(fn (int $id, string $slug) => [mb_strtolower($slug) => $id]);
        $places = $placeList->mapWithKeys(fn (int $id, string $name) => [mb_strtolower($name) => $id]);

        $rows = [];
        $errors = [];
        $slugs = [];

        foreach ($files as $file) {
            $name = basename($file);

            try {
                $data = $parser->parse((string) file_get_contents($file), $name);

                $data['category_id'] = $categories->get(mb_strtolower($data['category']));
                if ($data['category_id'] === null) {
                    throw new InvalidArgumentException(
                        "unknown category '{$data['category']}' (known: {$categoryList->keys()->implode(', ')})"
                    );
                }

                $data['place_id'] = null;
                if ($data['place'] !== null) {
                    $data['place_id'] = $places->get(mb_strtolower($data['place']));
                    if ($data['place_id'] === null) {
                        throw new InvalidArgumentException(
                            "unknown place '{$data['place']}' (known: {$placeList->keys()->implode(', ')})"
                        );
                    }
                }

                if (isset($slugs[$data['slug']])) {
                    throw new InvalidArgumentException("slug '{$data['slug']}' is also used by {$slugs[$data['slug']]}");
                }

                $missing = array_values(array_filter(
                    $this->localImages($data),
                    fn (string $image) => ! is_file(Post::mediaPath($image))
                ));
                if ($missing !== []) {
                    throw new InvalidArgumentException(
                        'image(s) not found in public/'.Post::MEDIA_DIR.': '.implode(', ', $missing)
                    );
                }

                $slugs[$data['slug']] = $name;
                $rows[] = $data;
            } catch (InvalidArgumentException $e) {
                $errors[] = "{$name}: {$e->getMessage()}";
            }
        }

        if ($errors !== []) {
            $this->error('Nothing imported. Fix these files first:');
            foreach ($errors as $error) {
                $this->line("  - {$error}");
            }

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        if (! $dryRun) {
            $this->optimizeImages($rows, $optimizer);
        }

        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];

        foreach ($rows as $data) {
            $post = Post::firstOrNew(['slug' => $data['slug']]);

            $publishedAt = $data['status'] === 'published'
                ? ($data['published_at'] ?? $post->published_at ?? now())
                : null;

            $post->fill([
                'title' => $data['title'],
                'summary' => $data['summary'],
                'content_md' => $data['content_md'],
                'category_id' => $data['category_id'],
                'place_id' => $data['place_id'],
                'image' => $data['image'],
                'image_alt' => $data['image_alt'],
                'status' => $data['status'],
                'published_at' => $publishedAt,
            ]);

            $post->content_html = Post::renderContent($data['content_md']);

            $state = ! $post->exists ? 'created' : ($post->isDirty() ? 'updated' : 'unchanged');

            if ($state !== 'unchanged') {
                if (! $dryRun) {
                    $post->save();
                }

                $note = $publishedAt !== null && $publishedAt->isFuture()
                    ? " (scheduled, visible from {$publishedAt->timezone(PostFileParser::TIMEZONE)->format('Y-m-d H:i')})"
                    : '';
                $this->line(sprintf('  %-8s %s%s', $state, $data['slug'], $note));
            }

            $counts[$state]++;
        }

        $orphans = Post::whereNotIn('slug', array_keys($slugs))->get();
        $deleted = 0;

        if ($orphans->isNotEmpty() && $this->option('prune')) {
            foreach ($orphans as $orphan) {
                if (! $dryRun) {
                    DB::transaction(function () use ($orphan) {
                        $orphan->webmentions()->delete();
                        $orphan->sentWebmentions()->delete();
                        $orphan->delete();
                    });
                }
                $this->line(sprintf('  %-8s %s', 'deleted', $orphan->slug));
                $deleted++;
            }
        }

        $prefix = $dryRun ? '[dry run] ' : '';
        $this->info("{$prefix}{$counts['created']} created, {$counts['updated']} updated, {$counts['unchanged']} unchanged, {$deleted} deleted.");

        if ($orphans->isNotEmpty() && ! $this->option('prune')) {
            $this->warn("{$orphans->count()} post(s) in the database have no file: {$orphans->pluck('slug')->implode(', ')}");
            $this->warn('Run with --prune to delete them.');
        }

        return self::SUCCESS;
    }

    private function optimizeImages(array $rows, ImageOptimizer $optimizer): void
    {
        $images = array_unique(array_merge(...array_map(fn (array $data) => $this->localImages($data), $rows)));

        foreach ($images as $image) {
            $result = $optimizer->optimize($image);

            if ($result !== null) {
                $this->line(sprintf('  %-8s %s', 'image', $result));
            }
        }
    }

    /**
     * Local image files a post uses: the cover + ![..](file) in the text (decoded).
     *
     * @return string[]
     */
    private function localImages(array $data): array
    {
        $files = $data['image'] !== null ? [$data['image']] : [];

        preg_match_all('/!\[[^\]]*\]\(\s*<?([^\s)>]+)/', $data['content_md'], $m);
        $files = array_merge($files, $m[1]);

        $local = array_filter($files, fn (string $file) => Post::isLocalMedia($file));

        return array_values(array_unique(array_map('rawurldecode', $local)));
    }
}
