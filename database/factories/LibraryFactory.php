<?php

namespace Database\Factories;

use App\Enums\LibraryType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaServer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Library>
 */
class LibraryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'media_server_id' => MediaServer::factory(),
            'key' => (string) fake()->unique()->numberBetween(1, 9999),
            'uuid' => (string) Str::uuid(),
            'title' => 'Library '.fake()->unique()->numberBetween(1, 9999),
            'type' => LibraryType::Movie,
            'sync_enabled' => true,
            'minimum_role' => MinimumRole::Guest,
        ];
    }

    public function ofType(LibraryType $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }
}
