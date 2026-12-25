<?php

namespace Database\Factories;

use App\Enums\SyncKind;
use App\Enums\SyncPhase;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Models\Library;
use App\Models\SyncRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SyncRun>
 */
class SyncRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'library_id' => Library::factory(),
            'kind' => SyncKind::Incremental,
            'trigger' => SyncTrigger::Schedule,
            'status' => SyncStatus::Completed,
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(4),
        ];
    }

    public function queued(): static
    {
        return $this->state(fn () => ['status' => SyncStatus::Queued, 'started_at' => null, 'finished_at' => null]);
    }

    public function running(): static
    {
        return $this->state(fn () => ['status' => SyncStatus::Running, 'finished_at' => null, 'phase' => SyncPhase::Listing]);
    }

    public function full(): static
    {
        return $this->state(fn () => ['kind' => SyncKind::Full]);
    }

    public function failed(string $error = 'The server did not answer in time.'): static
    {
        return $this->state(fn () => ['status' => SyncStatus::Failed, 'error' => $error]);
    }
}
