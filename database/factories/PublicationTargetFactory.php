<?php

namespace Database\Factories;

use App\Models\Publication;
use App\Models\PublicationTarget;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PublicationTarget>
 */
class PublicationTargetFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'publication_id' => Publication::factory(),
            'channel' => 'facebook',
            'status' => 'pending',
        ];
    }
}
