<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Place;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Post>
 */
class PostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => rtrim($this->faker->sentence(5), '.'),
            'summary' => $this->faker->sentence(14),
            'content_md' => collect($this->faker->paragraphs(4))->implode("\n\n"),
            'category_id' => Category::inRandomOrder()->value('id'),
            // ~70% of posts get a location
            'place_id' => $this->faker->boolean(70) ? Place::inRandomOrder()->value('id') : null,
            'status' => 'published',
            'published_at' => $this->faker->dateTimeBetween('-6 months', 'now'),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => 'draft', 'published_at' => null]);
    }
}
