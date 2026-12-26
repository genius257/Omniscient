<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemPerson;
use App\Models\MediaItemTag;
use App\Models\MediaPart;
use App\Models\MediaServer;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->viewer = User::factory()->create();
    $this->server = MediaServer::factory()->create();
});

/**
 * An item with genres and versions; each version is [attributes, part sizes in bytes, streams].
 *
 * @param  array<string, mixed>  $attributes
 * @param  list<string>  $genres
 * @param  list<array{0: array<string, mixed>, 1?: list<int>, 2?: list<array<string, mixed>>}>  $versions
 */
function catalogFilterItem(Library $library, MediaItemType $type, string $title, array $attributes = [], array $genres = [], array $versions = []): MediaItem
{
    $item = MediaItem::factory()->for($library)->ofType($type)->create(['title' => $title, 'title_sort' => $title, ...$attributes]);

    foreach ($genres as $genre) {
        MediaItemTag::query()->create(['media_item_id' => $item->id, 'kind' => 'genre', 'value' => $genre]);
    }

    foreach ($versions as $version) {
        $created = MediaVersion::query()->create(['media_item_id' => $item->id, ...$version[0]]);

        foreach ($version[1] ?? [] as $size) {
            MediaPart::query()->create(['media_version_id' => $created->id, 'media_item_id' => $item->id, 'size' => $size]);
        }

        foreach ($version[2] ?? [] as $stream) {
            MediaStream::query()->create(['media_version_id' => $created->id, ...$stream]);
        }
    }

    return $item;
}

/**
 * Add cast and crew to an item.
 *
 * @param  array<string, list<string>>  $people  kind => names in credit order
 */
function catalogFilterPeople(MediaItem $item, array $people): MediaItem
{
    foreach ($people as $kind => $names) {
        foreach ($names as $position => $name) {
            MediaItemPerson::query()->create(['media_item_id' => $item->id, 'kind' => $kind, 'name' => $name, 'position' => $position]);
        }
    }

    return $item;
}

function catalogFilterGigabytes(float $gigabytes): int
{
    return (int) round($gigabytes * 1024 ** 3);
}

/**
 * @return array<string, mixed>
 */
function catalogFilterAudio(string $codec, string $language, int $channels = 2): array
{
    return ['stream_type' => 2, 'codec' => $codec, 'language_code' => $language, 'channels' => $channels];
}

/**
 * @return array<string, mixed>
 */
function catalogFilterSubtitle(string $language, bool $external = false): array
{
    return ['stream_type' => 3, 'codec' => $external ? 'srt' : 'pgs', 'language_code' => $language, 'is_external' => $external];
}

/**
 * Four movies covering every video filter. Amber and Birch were added either side of midnight in Copenhagen.
 */
function catalogFilterMovies(Library $library): void
{
    catalogFilterItem($library, MediaItemType::Movie, 'Amber Harbor', ['year' => 1994, 'content_rating' => 'PG-13', 'plex_added_at' => '2024-05-11 22:30:00'], ['Drama'], [
        [['video_resolution' => '4k', 'hdr' => 'dolby_vision', 'video_codec' => 'hevc', 'audio_codec' => 'truehd', 'audio_channels' => 8, 'container' => 'mkv', 'bitrate' => 60000], [catalogFilterGigabytes(40)], [
            catalogFilterAudio('truehd', 'eng', 8), catalogFilterSubtitle('dan'), catalogFilterSubtitle('eng', external: true),
        ]],
    ]);
    catalogFilterItem($library, MediaItemType::Movie, 'Birch Valley', ['year' => 2001, 'content_rating' => 'R', 'plex_added_at' => '2024-05-11 21:30:00'], ['Comedy', 'Drama'], [
        [['video_resolution' => '1080', 'video_codec' => 'h264', 'audio_codec' => 'ac3', 'audio_channels' => 6, 'container' => 'mp4', 'bitrate' => 8000], [catalogFilterGigabytes(4), catalogFilterGigabytes(3)], [
            catalogFilterAudio('ac3', 'jpn', 6), catalogFilterSubtitle('eng'),
        ]],
    ]);
    catalogFilterItem($library, MediaItemType::Movie, 'Cedar Lane', ['year' => 2010, 'content_rating' => 'PG', 'plex_added_at' => '2024-06-01 12:00:00'], ['Comedy'], [
        [['video_resolution' => '720', 'video_codec' => 'h264', 'audio_codec' => 'aac', 'audio_channels' => 2, 'container' => 'avi', 'bitrate' => 2500], [catalogFilterGigabytes(1.5)], [
            catalogFilterAudio('aac', 'eng'),
        ]],
        [['video_resolution' => '4k', 'hdr' => 'hdr10', 'video_codec' => 'hevc', 'audio_codec' => 'eac3', 'audio_channels' => 6, 'container' => 'mkv', 'bitrate' => 25000], [catalogFilterGigabytes(20)], [
            catalogFilterAudio('eac3', 'fra', 6), catalogFilterSubtitle('fra', external: true),
        ]],
    ]);
    catalogFilterItem($library, MediaItemType::Movie, 'Dune Road', ['year' => null, 'plex_added_at' => '2024-06-02 12:00:00']);
}

/**
 * The titles of the listed items, in order.
 *
 * @return list<string>
 */
function catalogFilterTitles(TestResponse $response): array
{
    return array_column($response->inertiaProps('items.data'), 'title');
}

test('filters movies by every video filter', function (string $query, array $titles) {
    app(Settings::class)->setTimezone('Europe/Copenhagen');
    $library = Library::factory()->for($this->server)->create();
    catalogFilterMovies($library);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?'.$query);

    expect(catalogFilterTitles($response))->toBe($titles)
        ->and($response->inertiaProps('tabTotal'))->toBe(4);
})->with([
    'one genre' => ['genre[]=Comedy', ['Birch Valley', 'Cedar Lane']],
    'any of two genres' => ['genre[]=Comedy&genre[]=Drama', ['Amber Harbor', 'Birch Valley', 'Cedar Lane']],
    'content rating' => ['content_rating[]=PG-13', ['Amber Harbor']],
    'year from' => ['year_min=2000', ['Birch Valley', 'Cedar Lane']],
    'year range' => ['year_min=1990&year_max=2005', ['Amber Harbor', 'Birch Valley']],
    'added on a day in the install time zone' => ['added_from=2024-05-12&added_to=2024-05-12', ['Amber Harbor']],
    'added up to a day in the install time zone' => ['added_to=2024-05-11', ['Birch Valley']],
    'resolution of any version' => ['resolution[]=4k', ['Amber Harbor', 'Cedar Lane']],
    'SDR means no HDR' => ['hdr[]=sdr', ['Birch Valley', 'Cedar Lane']],
    'HDR kind' => ['hdr[]=hdr10', ['Cedar Lane']],
    'video codec' => ['video_codec[]=h264', ['Birch Valley', 'Cedar Lane']],
    'audio codec of a stream' => ['audio_codec[]=truehd', ['Amber Harbor']],
    'channels' => ['channels[]=6', ['Birch Valley', 'Cedar Lane']],
    'audio language' => ['audio_language[]=jpn', ['Birch Valley']],
    'subtitle language' => ['subtitle_language[]=eng', ['Amber Harbor', 'Birch Valley']],
    'subtitle source' => ['subtitle_source[]=external', ['Amber Harbor', 'Cedar Lane']],
    'subtitle language and source on the same stream' => ['subtitle_language[]=eng&subtitle_source[]=external', ['Amber Harbor']],
    'no stream with both subtitle language and source' => ['subtitle_language[]=dan&subtitle_source[]=external', []],
    'both subtitle sources' => ['subtitle_language[]=fra&subtitle_source[]=embedded&subtitle_source[]=external', ['Cedar Lane']],
    'size of a version from' => ['size_min=10', ['Amber Harbor', 'Cedar Lane']],
    'size adds up the files of a version' => ['size_min=6.5&size_max=7.5', ['Birch Valley']],
    'bitrate in Mb/s' => ['bitrate_min=20', ['Amber Harbor', 'Cedar Lane']],
    'container' => ['container[]=avi', ['Cedar Lane']],
    'several versions' => ['files[]=versions', ['Cedar Lane']],
    'a version split into parts' => ['files[]=parts', ['Birch Valley']],
    'either file layout' => ['files[]=parts&files[]=versions', ['Birch Valley', 'Cedar Lane']],
    'several filters together' => ['genre[]=Comedy&resolution[]=4k&audio_language[]=fra', ['Cedar Lane']],
]);

test('filters episodes by the genres of their show', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    catalogFilterItem($library, MediaItemType::Show, 'Quiet Harbor', ['rating_key' => '100'], ['Mystery']);
    catalogFilterItem($library, MediaItemType::Show, 'Loud Valley', ['rating_key' => '200'], ['Comedy']);
    catalogFilterItem($library, MediaItemType::Episode, 'Pilot', ['grandparent_rating_key' => '100', 'grandparent_title' => 'Quiet Harbor']);
    catalogFilterItem($library, MediaItemType::Episode, 'Laughs', ['grandparent_rating_key' => '200', 'grandparent_title' => 'Loud Valley']);
    $elsewhere = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    catalogFilterItem($elsewhere, MediaItemType::Show, 'Other Mystery', ['rating_key' => '200'], ['Mystery']);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, 'episodes']).'?genre[]=Mystery');

    expect(catalogFilterTitles($response))->toBe(['Pilot']);
    $response->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('facets.genre', ['options' => [
        ['value' => 'Comedy', 'label' => 'Comedy', 'count' => 1],
        ['value' => 'Mystery', 'label' => 'Mystery', 'count' => 1],
    ]])));
});

test('filters music by artist, format, lossless, bitrate and album year', function (string $tab, string $query, array $titles) {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create();
    catalogFilterItem($library, MediaItemType::Album, 'Blue Hour', ['rating_key' => '10', 'parent_title' => 'Cobalt', 'year' => 1999]);
    catalogFilterItem($library, MediaItemType::Album, 'Green Days', ['rating_key' => '20', 'parent_title' => 'Birch Band', 'year' => 2015]);
    catalogFilterItem($library, MediaItemType::Track, 'Guest Spot', ['parent_rating_key' => '10', 'grandparent_title' => 'Cobalt', 'original_title' => 'Amber Duo'], versions: [[['audio_codec' => 'flac', 'bitrate' => 1411]]]);
    catalogFilterItem($library, MediaItemType::Track, 'Own Song', ['parent_rating_key' => '10', 'grandparent_title' => 'Cobalt'], versions: [[['audio_codec' => 'mp3', 'bitrate' => 320]]]);
    catalogFilterItem($library, MediaItemType::Track, 'Field Notes', ['parent_rating_key' => '20', 'grandparent_title' => 'Birch Band', 'original_title' => 'Cobalt'], versions: [[['audio_codec' => 'alac', 'bitrate' => 900]]]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, $tab]).'?'.$query);

    expect(catalogFilterTitles($response))->toBe($titles);
})->with([
    'track artist or album artist' => ['tracks', 'artist[]=Cobalt', ['Field Notes', 'Guest Spot', 'Own Song']],
    'track artist only' => ['tracks', 'artist[]=Amber%20Duo', ['Guest Spot']],
    'format' => ['tracks', 'audio_codec[]=mp3', ['Own Song']],
    'lossless' => ['tracks', 'lossless=1', ['Field Notes', 'Guest Spot']],
    'bitrate in kb/s' => ['tracks', 'bitrate_min=500&bitrate_max=1000', ['Field Notes']],
    'album year' => ['tracks', 'year_max=2000', ['Guest Spot', 'Own Song']],
    'album artist' => ['albums', 'artist[]=Birch%20Band', ['Green Days']],
]);

test('counts facet values under every other active filter', function () {
    $library = Library::factory()->for($this->server)->create();
    catalogFilterMovies($library);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?genre[]=Comedy&resolution[]=4k');

    $response->assertInertia(fn (Assert $page) => $page
        ->missing('facets')
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('facets.genre.options', [
                ['value' => 'Comedy', 'label' => 'Comedy', 'count' => 1],
                ['value' => 'Drama', 'label' => 'Drama', 'count' => 1],
            ])
            ->where('facets.resolution.options', [
                ['value' => '4k', 'label' => '4K', 'count' => 1],
                ['value' => '1080', 'label' => '1080p', 'count' => 1],
                ['value' => '720', 'label' => '720p', 'count' => 1],
            ])
            ->where('facets.content_rating.options', [['value' => 'PG', 'label' => 'PG', 'count' => 1]])
            ->where('facets.hdr.options', [
                ['value' => 'hdr10', 'label' => 'HDR10', 'count' => 1],
                ['value' => 'sdr', 'label' => 'SDR', 'count' => 1],
            ])
            ->where('facets.audio_language.options', [
                ['value' => 'eng', 'label' => 'eng', 'count' => 1],
                ['value' => 'fra', 'label' => 'fra', 'count' => 1],
            ])
            ->where('facets.year', ['min' => 2010, 'max' => 2010])
            ->where('facets.size', ['min' => 1.5, 'max' => 20])
            ->missing('facets.added')));
});

test('counts items with several versions or a split version under the other filters', function () {
    $library = Library::factory()->for($this->server)->create();
    catalogFilterMovies($library);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?genre[]=Comedy&files[]=parts');

    expect(catalogFilterTitles($response))->toBe(['Birch Valley']);
    $response->assertInertia(fn (Assert $page) => $page
        ->where('filters.19', ['key' => 'files', 'label' => 'Files', 'kind' => 'options', 'selected' => ['parts'], 'searchable' => false])
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('facets.files.options', [
            ['value' => 'versions', 'label' => 'Several versions', 'count' => 1],
            ['value' => 'parts', 'label' => 'Split into parts', 'count' => 1],
        ])));
});

/**
 * Four movies for the language options: untagged and `und` streams, and files without audio or subtitles.
 */
function catalogFilterLanguageMovies(Library $library): void
{
    $untagged = ['stream_type' => 2, 'codec' => 'ac3', 'language_code' => null];
    catalogFilterItem($library, MediaItemType::Movie, 'Amber Harbor', versions: [
        [['video_resolution' => '1080'], [], [catalogFilterAudio('aac', 'eng'), $untagged, catalogFilterSubtitle('und')]],
    ]);
    catalogFilterItem($library, MediaItemType::Movie, 'Birch Valley', versions: [
        [['video_resolution' => '1080'], [], [catalogFilterAudio('aac', 'und')]],
    ]);
    catalogFilterItem($library, MediaItemType::Movie, 'Cedar Lane', versions: [
        [['video_resolution' => '1080'], [], [catalogFilterAudio('aac', 'fra'), catalogFilterSubtitle('eng', external: true)]],
    ]);
    catalogFilterItem($library, MediaItemType::Movie, 'Dune Road', versions: [
        [['video_resolution' => '1080'], [], [['stream_type' => 1, 'codec' => 'h264']]],
    ]);
}

test('filters by an unknown language and by having no stream of a kind', function (string $query, array $titles) {
    $library = Library::factory()->for($this->server)->create();
    catalogFilterLanguageMovies($library);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?'.$query);

    expect(catalogFilterTitles($response))->toBe($titles);
})->with([
    'audio without a language or tagged und' => ['audio_language[]=unknown', ['Amber Harbor', 'Birch Valley']],
    'no audio' => ['audio_language[]=none', ['Dune Road']],
    'no audio or a language' => ['audio_language[]=none&audio_language[]=fra', ['Cedar Lane', 'Dune Road']],
    'subtitles without a language' => ['subtitle_language[]=unknown', ['Amber Harbor']],
    'no subtitles' => ['subtitle_language[]=none', ['Birch Valley', 'Dune Road']],
    'unknown language and source on the same stream' => ['subtitle_language[]=unknown&subtitle_source[]=embedded', ['Amber Harbor']],
    'no subtitles cannot have a source' => ['subtitle_language[]=none&subtitle_source[]=external', []],
    'no subtitles or a language with a source' => ['subtitle_language[]=none&subtitle_language[]=eng&subtitle_source[]=external', ['Cedar Lane']],
]);

test('lists the unknown language and no streams first and pinned, with counts', function () {
    $library = Library::factory()->for($this->server)->create();
    catalogFilterLanguageMovies($library);

    $all = $this->actingAs($this->viewer)->get(route('libraries.show', $library));
    $external = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?subtitle_source[]=external');

    $all->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->where('facets.audio_language.options', [
            ['value' => 'unknown', 'label' => 'Unknown language', 'count' => 2, 'pinned' => true],
            ['value' => 'none', 'label' => 'No audio', 'count' => 1, 'pinned' => true],
            ['value' => 'eng', 'label' => 'eng', 'count' => 1],
            ['value' => 'fra', 'label' => 'fra', 'count' => 1],
        ])
        ->where('facets.subtitle_language.options', [
            ['value' => 'unknown', 'label' => 'Unknown language', 'count' => 1, 'pinned' => true],
            ['value' => 'none', 'label' => 'No subtitles', 'count' => 2, 'pinned' => true],
            ['value' => 'eng', 'label' => 'eng', 'count' => 1],
        ])));
    $external->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->where('facets.subtitle_language.options', [['value' => 'eng', 'label' => 'eng', 'count' => 1]])));
});

test('lists a selected facet value even when nothing matches it', function () {
    $library = Library::factory()->for($this->server)->create();
    catalogFilterMovies($library);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?content_rating[]=G');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('total', 0)
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('facets.content_rating.options', [
                ['value' => 'PG', 'label' => 'PG', 'count' => 1],
                ['value' => 'PG-13', 'label' => 'PG-13', 'count' => 1],
                ['value' => 'R', 'label' => 'R', 'count' => 1],
                ['value' => 'G', 'label' => 'G', 'count' => 0],
            ])
            ->where('facets.genre.options', [])
            ->where('facets.year', ['min' => null, 'max' => null])));
});

test('counts lossless tracks under the other filters', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create();
    catalogFilterItem($library, MediaItemType::Track, 'Guest Spot', ['grandparent_title' => 'Cobalt'], versions: [[['audio_codec' => 'flac', 'bitrate' => 1411]]]);
    catalogFilterItem($library, MediaItemType::Track, 'Own Song', ['grandparent_title' => 'Cobalt'], versions: [[['audio_codec' => 'mp3', 'bitrate' => 320]]]);
    catalogFilterItem($library, MediaItemType::Track, 'Field Notes', ['grandparent_title' => 'Birch Band'], versions: [[['audio_codec' => 'alac', 'bitrate' => 900]]]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, 'tracks']).'?artist[]=Cobalt&lossless=1');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('filters.3', ['key' => 'lossless', 'label' => 'Lossless', 'kind' => 'toggle', 'selected' => true])
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('facets.lossless', ['count' => 1])
            ->where('facets.audio_codec.options', [['value' => 'flac', 'label' => 'FLAC', 'count' => 1]])
            ->where('facets.bitrate', ['min' => 1411, 'max' => 1411])
            ->where('facets.artist.options', [
                ['value' => 'Birch Band', 'label' => 'Birch Band', 'count' => 1],
                ['value' => 'Cobalt', 'label' => 'Cobalt', 'count' => 1],
            ])));
});

test('filters by people, each picked person narrowing the results', function (string $query, array $titles) {
    $library = Library::factory()->for($this->server)->create();
    catalogFilterPeople(catalogFilterItem($library, MediaItemType::Movie, 'Amber Harbor'), ['actor' => ['Soren Ashcombe', 'Fenna Holloway'], 'director' => ['Ezra Starling']]);
    catalogFilterPeople(catalogFilterItem($library, MediaItemType::Movie, 'Birch Valley'), ['actor' => ['Soren Ashcombe'], 'writer' => ['Fenna Holloway']]);
    catalogFilterPeople(catalogFilterItem($library, MediaItemType::Movie, 'Cedar Lane'), ['actor' => ['Fenna Holloway'], 'director' => ['Ezra Starling']]);
    $elsewhere = Library::factory()->for($this->server)->create();
    catalogFilterPeople(catalogFilterItem($elsewhere, MediaItemType::Movie, 'Other Harbor'), ['actor' => ['Soren Ashcombe', 'Fenna Holloway']]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?'.$query);

    expect(catalogFilterTitles($response))->toBe($titles);
})->with([
    'one actor' => ['actor[]=Soren%20Ashcombe', ['Amber Harbor', 'Birch Valley']],
    'two actors means both' => ['actor[]=Soren%20Ashcombe&actor[]=Fenna%20Holloway', ['Amber Harbor']],
    'actor and director' => ['actor[]=Fenna%20Holloway&director[]=Ezra%20Starling', ['Amber Harbor', 'Cedar Lane']],
    'only the picked kind' => ['writer[]=Fenna%20Holloway', ['Birch Valley']],
    'unknown person' => ['actor[]=Nobody%20Known', []],
]);

test('filters episodes by their own people and shows by their cast only', function (string $tab, string $query, array $titles, int $activeFilters) {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    catalogFilterPeople(catalogFilterItem($library, MediaItemType::Show, 'Quiet Harbor', ['rating_key' => '100']), ['actor' => ['Soren Ashcombe'], 'director' => ['Ezra Starling']]);
    catalogFilterPeople(catalogFilterItem($library, MediaItemType::Episode, 'Pilot', ['grandparent_rating_key' => '100']), ['director' => ['Ezra Starling'], 'writer' => ['Fenna Holloway']]);
    catalogFilterPeople(catalogFilterItem($library, MediaItemType::Episode, 'Second', ['grandparent_rating_key' => '100']), ['director' => ['Liesl Carraway'], 'writer' => ['Fenna Holloway', 'Ezra Starling']]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, $tab]).'?'.$query);

    expect(catalogFilterTitles($response))->toBe($titles)
        ->and($response->inertiaProps('activeFilterCount'))->toBe($activeFilters);
})->with([
    'episode director' => ['episodes', 'director[]=Ezra%20Starling', ['Pilot'], 1],
    'episode writer' => ['episodes', 'writer[]=Fenna%20Holloway', ['Pilot', 'Second'], 1],
    'episodes do not inherit the show cast' => ['episodes', 'actor[]=Soren%20Ashcombe', [], 1],
    'show actor' => ['shows', 'actor[]=Soren%20Ashcombe', ['Quiet Harbor'], 1],
    'shows have no director filter' => ['shows', 'director[]=Nobody%20Known', ['Quiet Harbor'], 0],
]);

test('lists each tab\'s filters in panel order', function (LibraryType $libraryType, string $tab, array $labels, array $people) {
    $library = Library::factory()->for($this->server)->ofType($libraryType)->create();

    $filters = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, $tab]))->inertiaProps('filters');

    expect(array_column($filters, 'label', 'key'))->toBe($labels)
        ->and(array_values(array_filter($filters, fn (array $filter): bool => $filter['kind'] === 'people')))->toBe(array_map(
            fn (string $key): array => ['key' => $key, 'label' => $labels[$key], 'kind' => 'people', 'selected' => []],
            $people,
        ));
})->with([
    'movies' => [LibraryType::Movie, 'movies', [
        'year' => 'Year', 'genre' => 'Genre', 'actor' => 'Actor', 'director' => 'Director', 'writer' => 'Writer', 'added' => 'Added',
        'content_rating' => 'Content rating', 'studio' => 'Studio', 'resolution' => 'Resolution', 'hdr' => 'HDR', 'video_codec' => 'Video codec',
        'audio_codec' => 'Audio codec', 'channels' => 'Channels', 'audio_language' => 'Audio language', 'subtitle_language' => 'Subtitle language',
        'subtitle_source' => 'Subtitle source', 'size' => 'File size', 'bitrate' => 'Bitrate', 'container' => 'Container', 'files' => 'Files',
    ], ['actor', 'director', 'writer']],
    'episodes' => [LibraryType::Show, 'episodes', [
        'year' => 'Year', 'genre' => 'Genre', 'actor' => 'Actor', 'director' => 'Director', 'writer' => 'Writer', 'added' => 'Added',
        'content_rating' => 'Content rating', 'resolution' => 'Resolution', 'hdr' => 'HDR', 'video_codec' => 'Video codec',
        'audio_codec' => 'Audio codec', 'channels' => 'Channels', 'audio_language' => 'Audio language', 'subtitle_language' => 'Subtitle language',
        'subtitle_source' => 'Subtitle source', 'size' => 'File size', 'bitrate' => 'Bitrate', 'container' => 'Container', 'files' => 'Files',
    ], ['actor', 'director', 'writer']],
    'shows' => [LibraryType::Show, 'shows', [
        'year' => 'Year', 'genre' => 'Genre', 'actor' => 'Actor', 'added' => 'Added', 'content_rating' => 'Content rating', 'studio' => 'Studio',
    ], ['actor']],
    'albums' => [LibraryType::Music, 'albums', [
        'artist' => 'Artist', 'year' => 'Year', 'genre' => 'Genre', 'studio' => 'Record label', 'added' => 'Added',
    ], []],
]);

test('counts each person filter as one active filter and keeps the picks in the canonical query', function () {
    $library = Library::factory()->for($this->server)->create();

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?studio[]=Northwind%20Films&director[]=Ezra%20Starling&actor[]=Soren%20Ashcombe&actor[]=Fenna%20Holloway&actor[]=Fenna%20Holloway&actor[]=');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('activeFilterCount', 3)
        ->where('query', 'actor[]=Fenna%20Holloway&actor[]=Soren%20Ashcombe&director[]=Ezra%20Starling&studio[]=Northwind%20Films')
        ->where('filters.2', ['key' => 'actor', 'label' => 'Actor', 'kind' => 'people', 'selected' => ['Fenna Holloway', 'Soren Ashcombe']])
        ->where('filters.3.selected', ['Ezra Starling'])
        ->where('filters.7', ['key' => 'studio', 'label' => 'Studio', 'kind' => 'options', 'selected' => ['Northwind Films'], 'searchable' => true]));
});

test('filters by studio and record label with counts, and gives person filters no facet', function () {
    $movies = Library::factory()->for($this->server)->create();
    catalogFilterPeople(catalogFilterItem($movies, MediaItemType::Movie, 'Amber Harbor', ['studio' => 'Northwind Films']), ['actor' => ['Soren Ashcombe']]);
    catalogFilterPeople(catalogFilterItem($movies, MediaItemType::Movie, 'Birch Valley', ['studio' => 'Northwind Films']), ['actor' => ['Soren Ashcombe']]);
    catalogFilterItem($movies, MediaItemType::Movie, 'Cedar Lane', ['studio' => 'Glasshouse Media']);
    catalogFilterItem($movies, MediaItemType::Movie, 'Dune Road', ['studio' => null]);
    $music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create();
    catalogFilterItem($music, MediaItemType::Album, 'Blue Hour', ['studio' => 'Moss Records']);
    catalogFilterItem($music, MediaItemType::Album, 'Green Days', ['studio' => 'Glimmer Audio']);

    $byStudio = $this->actingAs($this->viewer)->get(route('libraries.show', $movies).'?studio[]=Glasshouse%20Media');
    $byActor = $this->actingAs($this->viewer)->get(route('libraries.show', $movies).'?actor[]=Soren%20Ashcombe');
    $byLabel = $this->actingAs($this->viewer)->get(route('libraries.show', [$music, 'albums']).'?studio[]=Moss%20Records');

    expect(catalogFilterTitles($byStudio))->toBe(['Cedar Lane'])
        ->and(catalogFilterTitles($byLabel))->toBe(['Blue Hour']);
    $byStudio->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->where('facets.studio.options', [
            ['value' => 'Northwind Films', 'label' => 'Northwind Films', 'count' => 2],
            ['value' => 'Glasshouse Media', 'label' => 'Glasshouse Media', 'count' => 1],
        ])));
    $byActor->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->where('facets.studio.options', [['value' => 'Northwind Films', 'label' => 'Northwind Films', 'count' => 2]])
        ->missing('facets.actor')
        ->missing('facets.director')
        ->missing('facets.writer')));
    $byLabel->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
        ->where('facets.studio.options', [
            ['value' => 'Glimmer Audio', 'label' => 'Glimmer Audio', 'count' => 1],
            ['value' => 'Moss Records', 'label' => 'Moss Records', 'count' => 1],
        ])));
});
