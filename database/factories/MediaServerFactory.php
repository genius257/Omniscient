<?php

namespace Database\Factories;

use App\Enums\MediaServerType;
use App\Models\MediaServer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Synthetic linked servers. Addresses use the reserved .test domain; tokens are random.
 *
 * @extends Factory<MediaServer>
 */
class MediaServerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => MediaServerType::Plex,
            'identifier' => Str::lower(Str::random(40)),
            'name' => 'Server '.fake()->unique()->numberBetween(1, 9999),
            'base_url' => 'http://plex-'.fake()->unique()->numberBetween(1, 9999).'.test:32400',
            'access_token' => Str::random(20),
            'version' => '1.42.2.10156-f737b826c',
            'platform' => 'Linux',
            'owned' => true,
            'last_seen_at' => null,
        ];
    }
}
