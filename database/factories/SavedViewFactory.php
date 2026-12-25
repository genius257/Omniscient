<?php

namespace Database\Factories;

use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\SavedView;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedView>
 */
class SavedViewFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'library_id' => Library::factory(),
            'item_type' => MediaItemType::Movie,
            'name' => 'View '.fake()->unique()->numberBetween(1, 99999),
            'query' => 'sort=title&order=asc',
        ];
    }
}
