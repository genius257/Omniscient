<?php

namespace App\Models;

use App\Enums\MediaItemType;
use Carbon\CarbonImmutable;
use Database\Factories\MediaItemFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $library_id
 * @property string $rating_key
 * @property MediaItemType $type
 * @property string|null $parent_rating_key
 * @property string|null $grandparent_rating_key
 * @property string|null $guid
 * @property string|null $merge_key
 * @property string $title
 * @property string|null $title_sort
 * @property string|null $original_title
 * @property string|null $parent_title
 * @property string|null $grandparent_title
 * @property int|null $year
 * @property int|null $index
 * @property int|null $parent_index
 * @property string|null $summary
 * @property string|null $content_rating
 * @property string|null $studio
 * @property CarbonImmutable|null $originally_available_at
 * @property int|null $duration
 * @property int|null $leaf_count
 * @property int|null $child_count
 * @property string|null $audience_rating
 * @property int|null $rating_count how many people rated the item (Plex `ratingCount`; Last.fm listeners of a track)
 * @property string|null $thumb
 * @property string|null $art
 * @property CarbonImmutable|null $plex_added_at
 * @property CarbonImmutable|null $plex_updated_at
 * @property CarbonImmutable|null $details_synced_at
 * @property bool $needs_details set when an item is new or changed; cleared once its details are read
 * @property int|null $last_seen_run_id
 * @property int|null $total_size bytes of the item's files, or of its episodes' or tracks' files for shows, seasons, artists and albums (TotalSizes)
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Library $library
 * @property-read Collection<int, MediaItemExternalId> $externalIds
 * @property-read Collection<int, MediaItemTag> $tags
 * @property-read Collection<int, MediaVersion> $versions
 * @property-read Collection<int, MediaItemPerson> $people
 *
 * One indexed item from a server's library. Parents are referenced by the server's rating keys (unique per
 * server, so per library). `merge_key` groups the same title across servers (SPEC Q12).
 */
#[Guarded(['id'])]
class MediaItem extends Model
{
    /** @use HasFactory<MediaItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaItemType::class,
            'originally_available_at' => 'date',
            'plex_added_at' => 'datetime',
            'plex_updated_at' => 'datetime',
            'details_synced_at' => 'datetime',
            'needs_details' => 'boolean',
            'total_size' => 'integer',
            'rating_count' => 'integer',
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
     * @return HasMany<MediaItemExternalId, $this>
     */
    public function externalIds(): HasMany
    {
        return $this->hasMany(MediaItemExternalId::class);
    }

    /**
     * @return HasMany<MediaItemTag, $this>
     */
    public function tags(): HasMany
    {
        return $this->hasMany(MediaItemTag::class);
    }

    /**
     * @return HasMany<MediaVersion, $this>
     */
    public function versions(): HasMany
    {
        return $this->hasMany(MediaVersion::class);
    }

    /**
     * Cast and crew, in the server's order within each kind.
     *
     * @return HasMany<MediaItemPerson, $this>
     */
    public function people(): HasMany
    {
        return $this->hasMany(MediaItemPerson::class)->orderBy('position');
    }

    /**
     * The distinct values of one kind of the item's tags (see ServerItem's kinds), in stored order.
     *
     * @return list<string>
     */
    public function tagValues(string $kind): array
    {
        return array_values($this->tags
            ->where('kind', $kind)
            ->map(fn (MediaItemTag $tag): string => $tag->value)
            ->unique()
            ->all());
    }

    /**
     * The URL of the item's poster (`thumb`) or background (`art`) through Omniscient's artwork cache, or null
     * when the server has none. The width is snapped to the cache's sizes by the artwork route.
     */
    public function artworkUrl(string $kind = 'thumb', ?int $width = null): ?string
    {
        if (($kind === 'art' ? $this->art : $this->thumb) === null) {
            return null;
        }

        return route('artwork', ['mediaItem' => $this->id, 'kind' => $kind, ...$width !== null ? ['width' => $width] : []], false);
    }
}
