<?php

namespace Database\Factories;

use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Synthetic indexed items (made-up titles).
 *
 * @extends Factory<MediaItem>
 */
class MediaItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $ratingKey = (string) fake()->unique()->numberBetween(1000, 999999);

        return [
            'library_id' => Library::factory(),
            'rating_key' => $ratingKey,
            'type' => MediaItemType::Movie,
            'guid' => 'plex://movie/'.fake()->unique()->regexify('[0-9a-f]{24}'),
            'title' => 'Synthetic Title '.$ratingKey,
            'title_sort' => 'Synthetic Title '.$ratingKey,
            'year' => fake()->numberBetween(1950, 2026),
            'thumb' => "/library/metadata/{$ratingKey}/thumb/1700000000",
            'art' => "/library/metadata/{$ratingKey}/art/1700000000",
            'plex_added_at' => now()->subDays(30),
            'plex_updated_at' => now()->subDays(10),
        ];
    }

    public function ofType(MediaItemType $type): static
    {
        return $this->state(fn () => ['type' => $type, 'guid' => 'plex://'.$type->value.'/'.fake()->unique()->regexify('[0-9a-f]{24}')]);
    }
}
