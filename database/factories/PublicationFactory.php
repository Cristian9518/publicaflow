<?php

namespace Database\Factories;

use App\Models\Publication;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Publication>
 */
class PublicationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $title = fake()->unique()->sentence(4);

        return [
            'title' => $title,
            'slug' => Str::slug($title),
            'category' => fake()->randomElement(array_keys(Publication::CATEGORIES)),
            'summary' => fake()->paragraph(),
            'status' => 'draft',
        ];
    }

    public function approved(): static
    {
        return $this->state(['status' => 'approved']);
    }
}
