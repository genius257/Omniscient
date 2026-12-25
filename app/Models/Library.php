<?php

namespace App\Models;

use App\Enums\LibraryType;
use App\Enums\MinimumRole;
use Carbon\CarbonImmutable;
use Database\Factories\LibraryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection as SupportCollection;

/**
 * @property int $id
 * @property int $media_server_id
 * @property string $key
 * @property string|null $uuid
 * @property string $title
 * @property LibraryType $type
 * @property bool $sync_enabled
 * @property MinimumRole $minimum_role
 * @property CarbonImmutable|null $last_synced_at start of the last successful sync (incremental syncs ask Plex for changes since then)
 * @property CarbonImmutable|null $last_full_synced_at
 * @property array<string, int>|null $item_counts items per type (e.g. {"show": 120, "episode": 8532}), stored when a sync finishes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read MediaServer $mediaServer
 * @property-read Collection<int, MediaItem> $items
 * @property-read Collection<int, SyncRun> $syncRuns
 * @property-read SyncRun|null $latestSyncRun
 *
 * A library (Plex: section) on a linked server. `key` is the server's own section key.
 */
#[Fillable(['media_server_id', 'key', 'uuid', 'title', 'type', 'sync_enabled', 'minimum_role'])]
class Library extends Model
{
    /** @use HasFactory<LibraryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LibraryType::class,
            'sync_enabled' => 'boolean',
            'minimum_role' => MinimumRole::class,
            'last_synced_at' => 'datetime',
            'last_full_synced_at' => 'datetime',
            'item_counts' => 'array',
        ];
    }

    /**
     * @return BelongsTo<MediaServer, $this>
     */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }

    /**
     * @return HasMany<MediaItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MediaItem::class);
    }

    /**
     * @return HasMany<SyncRun, $this>
     */
    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    /**
     * @return HasOne<SyncRun, $this>
     */
    public function latestSyncRun(): HasOne
    {
        return $this->hasOne(SyncRun::class)->latestOfMany();
    }

    /**
     * Display titles keyed by library id: each library's title, with its server's name added when another
     * library in the list has the same title, such as "Movies (Attic)".
     *
     * @param  SupportCollection<int, self>  $libraries  with `mediaServer` loaded
     * @return array<int, string>
     */
    public static function displayTitles(SupportCollection $libraries): array
    {
        $titleCounts = $libraries->countBy(fn (self $library): string => $library->title);

        return $libraries->mapWithKeys(fn (self $library): array => [
            $library->id => $titleCounts[$library->title] > 1 ? "{$library->title} ({$library->mediaServer->name})" : $library->title,
        ])->all();
    }

    /**
     * Whether the viewer may browse this library: sync is on and the viewer meets its minimum role (SPEC Q10).
     */
    public function isVisibleTo(?User $viewer): bool
    {
        return $this->sync_enabled && $this->minimum_role->allows($viewer);
    }

    /**
     * Libraries the viewer may browse; the query form of `isVisibleTo()`.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $viewer): void
    {
        $roles = array_values(array_filter(MinimumRole::cases(), fn (MinimumRole $role): bool => $role->allows($viewer)));

        $query->where('sync_enabled', true)->whereIn('minimum_role', $roles);
    }
}
