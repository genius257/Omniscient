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
use App\Services\Catalog\Filters\FilesFilter;
use App\Services\Catalog\Filters\Filter;
use App\Services\Catalog\Filters\HdrFilter;
use App\Services\Catalog\Filters\LanguageFilter;
use App\Services\Catalog\Filters\LibraryFilter;
use App\Services\Catalog\Filters\LosslessFilter;
use App\Services\Catalog\Filters\PeopleFilter;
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
     * Person filter labels by kind (the kind is also the filter's URL key).
     */
    private const array PEOPLE = ['actor' => 'Actor', 'director' => 'Director', 'writer' => 'Writer'];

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
                ...self::people($type),
                $added,
                new ColumnOptionsFilter('content_rating', 'Content rating', 'content_rating'),
                new ColumnOptionsFilter('studio', 'Studio', 'studio', searchable: true),
            ],
            MediaItemType::Artist => [$genre, $added],
            MediaItemType::Album => [
                new ColumnOptionsFilter('artist', 'Artist', 'parent_title', searchable: true),
                new ColumnRangeFilter('year', 'Year', 'year'),
                $genre,
                new ColumnOptionsFilter('studio', 'Record label', 'studio', searchable: true),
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
     * The kinds of people (actor, director, writer) a tab of this type can be filtered by. Shows list their
     * cast; directors and writers are credited on episodes.
     *
     * @return list<string>
     */
    public static function peopleKinds(MediaItemType $type): array
    {
        return match ($type) {
            MediaItemType::Movie, MediaItemType::Episode => ['actor', 'director', 'writer'],
            MediaItemType::Show => ['actor'],
            default => [],
        };
    }

    /**
     * @return list<Filter<mixed>>
     */
    private static function video(MediaItemType $type, AddedFilter $added): array
    {
        $subtitleLanguage = new LanguageFilter('subtitle_language', 'Subtitle language', StreamOptionsFilter::SUBTITLE);
        $subtitleSource = new SubtitleSourceFilter;
        $subtitleLanguage->shareStreamWith($subtitleSource);
        // Plex gives episodes no studio of their own.
        $studio = $type === MediaItemType::Movie ? [new ColumnOptionsFilter('studio', 'Studio', 'studio', searchable: true)] : [];

        return [
            new ColumnRangeFilter('year', 'Year', 'year'),
            new TagFilter('genre', 'Genre', 'genre', viaShow: $type === MediaItemType::Episode),
            ...self::people($type),
            $added,
            new ColumnOptionsFilter('content_rating', 'Content rating', 'content_rating'),
            ...$studio,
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
            new FilesFilter,
        ];
    }

    /**
     * @return list<PeopleFilter>
     */
    private static function people(MediaItemType $type): array
    {
        return array_map(fn (string $kind): PeopleFilter => new PeopleFilter($kind, self::PEOPLE[$kind], $kind), self::peopleKinds($type));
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
