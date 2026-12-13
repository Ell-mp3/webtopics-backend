<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    private const CATEGORIES = ['IT', 'Knitting & Crochet', 'Horsies', 'Life', 'Moto'];

    public function run(): void
    {
        $slugs = [];

        foreach (self::CATEGORIES as $name) {
            $slug = Str::slug($name);
            $slugs[] = $slug;

            Category::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }

        Category::whereNotIn('slug', $slugs)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')
                ->from('posts')
                ->whereColumn('posts.category_id', 'categories.id'))
            ->delete();
    }
}
