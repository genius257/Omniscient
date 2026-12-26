<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use Illuminate\Contracts\Database\Query\Expression as SqlExpression;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * The sort options of each library tab and the ORDER BY they stand for. Every sortable table column has one
 * (SPEC Q38). Ties are always broken by id so pages stay stable. Version-based sorts (resolution, codecs,
 * bitrate) use the item's best version; size is the item's stored total (all of its files, or of its episodes'
 * or tracks' files; see TotalSizes).
 */
final class Sorts
{
    public const string DEFAULT = 'title';

    /**
     * @var array<string, string>
     */
    private const array LABELS = [
        'title' => 'Title',
        'year' => 'Year',
        'added' => 'Date added',
        'released' => 'Release date',
        'aired' => 'Air date',
        'duration' => 'Duration',
        'rating' => 'Rating',
        'resolution' => 'Resolution',
        'hdr' => 'HDR',
        'video' => 'Video codec',
        'audio' => 'Audio codec',
        'size' => 'File size',
        'bitrate' => 'Bitrate',
        'seasons' => 'Seasons',
        'episodes' => 'Episodes',
        'content_rating' => 'Content rating',
        'show' => 'Show',
        'episode' => 'Episode number',
        'albums' => 'Albums',
        'tracks' => 'Tracks',
        'artist' => 'Artist',
        'album' => 'Album',
        'format' => 'Format',
    ];

    /**
     * The sort values of a tab, in menu order.
     *
     * @return list<string>
     */
    public static function valuesFor(MediaItemType $type): array
    {
        return match ($type) {
            MediaItemType::Movie => ['title', 'year', 'added', 'released', 'duration', 'rating', 'resolution', 'hdr', 'video', 'audio', 'size', 'bitrate'],
            MediaItemType::Show => ['title', 'year', 'added', 'released', 'rating', 'seasons', 'episodes', 'content_rating', 'size'],
            MediaItemType::Episode => ['title', 'show', 'episode', 'aired', 'added', 'duration', 'rating', 'resolution', 'hdr', 'video', 'audio', 'size', 'bitrate'],
            MediaItemType::Artist => ['title', 'added', 'albums', 'rating', 'size'],
            MediaItemType::Album => ['title', 'artist', 'year', 'added', 'released', 'rating', 'tracks', 'size'],
            MediaItemType::Track => ['title', 'artist', 'album', 'duration', 'format', 'size', 'added'],
            MediaItemType::Season => ['title'],
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function optionsFor(MediaItemType $type): array
    {
        return array_map(fn (string $value): array => ['value' => $value, 'label' => self::LABELS[$value]], self::valuesFor($type));
    }

    /**
     * Order the item query by the sort, then by id in the same direction.
     *
     * @param  'asc'|'desc'  $direction
     */
    public static function apply(Builder $items, MediaItemType $type, string $sort, string $direction): void
    {
        foreach (self::keys($type, $sort) as $key) {
            $items->orderBy($key, $direction);
        }

        $items->orderBy('media_items.id', $direction);
    }

    /**
     * The sort key of the title sort: the server's sort title (for example without a leading "The"), else the
     * title, lower-cased so that case does not split letters apart.
     */
    public const string TITLE_KEY = 'lower(coalesce(media_items.title_sort, media_items.title))';

    /**
     * The first character of the title sort key (not lower-cased), for the A-Z jump list.
     */
    public const string INITIAL = 'upper(substr(coalesce(media_items.title_sort, media_items.title), 1, 1))';

    /**
     * Columns (wrapped by the query builder) and SQL expressions to order by. The expressions name no
     * reserved words, so they need no quoting on any supported database.
     *
     * @return list<string|SqlExpression>
     */
    private static function keys(MediaItemType $type, string $sort): array
    {
        return match ($sort) {
            'year' => ['media_items.year'],
            'added' => ['media_items.plex_added_at'],
            'released', 'aired' => ['media_items.originally_available_at'],
            'duration' => ['media_items.duration'],
            'rating' => ['media_items.audience_rating'],
            'seasons', 'albums' => ['media_items.child_count'],
            'episodes', 'tracks' => ['media_items.leaf_count'],
            'content_rating' => ['media_items.content_rating'],
            'resolution' => [self::version("max(case fv.video_resolution when '4k' then 6 when '1080' then 5 when '720' then 4 when '576' then 3 when '480' then 2 when 'sd' then 1 else 0 end)")],
            'hdr' => [self::version("max(case fv.hdr when 'dolby_vision' then 4 when 'hdr10_plus' then 3 when 'hdr10' then 2 when 'hlg' then 1 else 0 end)")],
            'video' => [self::version('min(fv.video_codec)')],
            'audio' => [self::version('min(fv.audio_codec)')],
            'bitrate' => [self::version('max(fv.bitrate)')],
            'format' => [self::version('min(fv.audio_codec)'), self::version('max(fv.bitrate)')],
            'size' => ['media_items.total_size'],
            'show' => ['media_items.grandparent_title', 'media_items.parent_index', 'media_items.index'],
            'episode' => ['media_items.parent_index', 'media_items.index', 'media_items.grandparent_title'],
            'artist' => $type === MediaItemType::Track
                ? [new Expression('coalesce(media_items.original_title, media_items.grandparent_title)'), 'media_items.parent_title', 'media_items.parent_index', 'media_items.index']
                : ['media_items.parent_title', 'media_items.year'],
            'album' => ['media_items.parent_title', 'media_items.parent_index', 'media_items.index'],
            default => [new Expression(self::TITLE_KEY)],
        };
    }

    /**
     * An aggregate over the item's versions (aliased `fv`).
     *
     * @param  literal-string  $aggregate
     */
    private static function version(string $aggregate): SqlExpression
    {
        return new Expression("(select {$aggregate} from media_versions as fv where fv.media_item_id = media_items.id)");
    }
}
