<?php

namespace App\Models;

use App\Enums\MediaItemType;
use App\Enums\SyncKind;
use App\Enums\SyncPhase;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use Carbon\CarbonImmutable;
use Database\Factories\SyncRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Date;

/**
 * @property int $id
 * @property int $library_id
 * @property SyncKind $kind
 * @property SyncTrigger $trigger
 * @property SyncStatus $status
 * @property SyncPhase|null $phase
 * @property array<string, mixed>|null $cursor listing: {type, offset}; details and sweep: {after} (last media item id read); finish: {after_key} (last rating key whose size total was refreshed); always {step}, the number of the next step (RunSyncStep)
 * @property int $progress_current
 * @property int|null $progress_total
 * @property int $items_added
 * @property int $items_updated
 * @property int $items_removed
 * @property string|null $error
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Library $library
 *
 * One sync of one library. A run advances through phases in short queued steps; `cursor` holds where the
 * next step continues.
 */
#[Fillable([
    'library_id', 'kind', 'trigger', 'status', 'phase', 'cursor', 'progress_current', 'progress_total',
    'items_added', 'items_updated', 'items_removed', 'error', 'started_at', 'finished_at',
])]
class SyncRun extends Model
{
    /** @use HasFactory<SyncRunFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => SyncKind::class,
            'trigger' => SyncTrigger::class,
            'status' => SyncStatus::class,
            'phase' => SyncPhase::class,
            'cursor' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Library, $this>
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * Queued or running runs.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereIn('status', [SyncStatus::Queued, SyncStatus::Running]);
    }

    /**
     * What the run is doing, in plain English ("Listing episodes"); null while queued or finished.
     */
    public function phaseLabel(): ?string
    {
        return match ($this->phase) {
            SyncPhase::Listing => 'Listing '.strtolower(MediaItemType::tryFrom($this->cursorString('type') ?? '')?->pluralLabel() ?? 'items'),
            SyncPhase::Details => 'Reading media details',
            SyncPhase::Sweep => 'Removing deleted items',
            SyncPhase::Finish => 'Adding up file sizes',
            null => null,
        };
    }

    public function durationSeconds(): ?int
    {
        if ($this->started_at === null || $this->finished_at === null) {
            return null;
        }

        return max(0, (int) $this->started_at->diffInSeconds($this->finished_at));
    }

    /**
     * Stop the run with a reason an admin can read. Finished runs are left alone.
     */
    public function markFailed(string $error): void
    {
        if (! $this->status->isActive()) {
            return;
        }

        $this->forceFill([
            'status' => SyncStatus::Failed,
            'error' => $error,
            'finished_at' => Date::now(),
        ])->save();
    }

    public function cursorString(string $key): ?string
    {
        $value = $this->cursor[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function cursorInt(string $key): int
    {
        $value = $this->cursor[$key] ?? null;

        return is_int($value) ? $value : 0;
    }
}
