<?php

namespace App\Services\Catalog;

use App\Enums\MediaItemType;
use App\Models\Library;
use App\Services\Catalog\Filters\AddedFilter;
use App\Services\Catalog\Filters\AlbumYearFilter;
use App\Services\Catalog\Filters\BitrateFilter;
use App\Services\Catalog\Filters\ChannelsFilter;
use App\Services\Catalog\Filters\ColumnOptionsFilter;
use App\Services\Catalog\Filters\ColumnRangeFilter;
use App\Services\Catalog\Filters\Filter;
use App\Services\Catalog\Filters\HdrFilter;
use App\Services\Catalog\Filters\LanguageFilter;
use App\Services\Catalog\Filters\LibraryFilter;
use App\Services\Catalog\Filters\LosslessFilter;
use App\Services\Catalog\Filters\ResolutionFilter;
use App\Services\Catalog\Filters\ServerFilter;
use App\Services\Catalog\Filters\SizeFilter;
use App\Services\Catalog\Filters\StreamOptionsFilter;
use App\Services\Catalog\Filters\SubtitleSourceFilter;
use App\Services\Catalog\Filters\TagFilter;
use App\Services\Catalog\Filters\TrackArtistFilter;
use App\Services\Catalog\Filters\VersionOptionsFilter;
use Illuminate\Support\Collection;

/**
 * The filters of each library tab (SPEC Q38), in panel order; the order is also the canonical query's key
 * order. Later milestones add status/completeness (M6), requested (M7) and has open issue (M8) here.
 */
final class FilterRegistry
{
    /**
     * @param  Collection<int, Library>|null  $searchLibraries  the libraries in scope on the search page (with
     *                                                          their servers loaded); null on a library page
     * @return list<Filter<mixed>>
     */
    public static function for(MediaItemType $type, string $timezone, ?Collection $searchLibraries = null): array
    {
        $added = new AddedFilter($timezone);
        $genre = new TagFilter('genre', 'Genre', 'genre');

        $filters = match ($type) {
            MediaItemType::Movie, MediaItemType::Episode => self::video($type, $added),
            MediaItemType::Show => [
                new ColumnRangeFilter('year', 'Year', 'year'),
                $genre,
                $added,
                new ColumnOptionsFilter('content_rating', 'Content rating', 'content_rating'),
            ],
            MediaItemType::Artist => [$genre, $added],
            MediaItemType::Album => [
                new ColumnOptionsFilter('artist', 'Artist', 'parent_title', searchable: true),
                new ColumnRangeFilter('year', 'Year', 'year'),
                $genre,
                $added,
            ],
            MediaItemType::Track => [
                new TrackArtistFilter,
                new AlbumYearFilter,
                new VersionOptionsFilter('audio_codec', 'Format', 'audio_codec', self::codecLabel(...)),
                new LosslessFilter,
                new BitrateFilter(1),
                $added,
            ],
            MediaItemType::Season => [],
        };

        if ($searchLibraries === null) {
            return $filters;
        }

        return [...self::scopeFilters($searchLibraries), ...$filters];
    }

    /**
     * @return list<Filter<mixed>>
     */
    private static function video(MediaItemType $type, AddedFilter $added): array
    {
        $subtitleLanguage = new LanguageFilter('subtitle_language', 'Subtitle language', StreamOptionsFilter::SUBTITLE);
        $subtitleSource = new SubtitleSourceFilter;
        $subtitleLanguage->shareStreamWith($subtitleSource);

        return [
            new ColumnRangeFilter('year', 'Year', 'year'),
            new TagFilter('genre', 'Genre', 'genre', viaShow: $type === MediaItemType::Episode),
            $added,
            new ColumnOptionsFilter('content_rating', 'Content rating', 'content_rating'),
            new ResolutionFilter,
            new HdrFilter,
            new VersionOptionsFilter('video_codec', 'Video codec', 'video_codec', self::codecLabel(...)),
            new StreamOptionsFilter('audio_codec', 'Audio codec', StreamOptionsFilter::AUDIO, 'codec', self::codecLabel(...)),
            new ChannelsFilter,
            new LanguageFilter('audio_language', 'Audio language', StreamOptionsFilter::AUDIO),
            $subtitleLanguage,
            $subtitleSource,
            new SizeFilter,
            new BitrateFilter(1000),
            new VersionOptionsFilter('container', 'Container', 'container', strtoupper(...)),
        ];
    }

    /**
     * Library and server filters for the search page. Libraries that share a title get their server's name.
     *
     * @param  Collection<int, Library>  $libraries
     * @return list<Filter<mixed>>
     */
    private static function scopeFilters(Collection $libraries): array
    {
        $labels = Library::displayTitles($libraries);
        $servers = [];
        $serverOfLibrary = [];

        foreach ($libraries as $library) {
            $servers[$library->media_server_id] = $library->mediaServer->name;
            $serverOfLibrary[$library->id] = $library->media_server_id;
        }

        return [new LibraryFilter($labels), new ServerFilter($servers, $serverOfLibrary)];
    }

    private static function codecLabel(string $codec): string
    {
        return Format::codec($codec) ?? $codec;
    }
}
