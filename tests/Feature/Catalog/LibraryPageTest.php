<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaPart;
use App\Models\MediaServer;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use App\Models\SavedView;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->server = MediaServer::factory()->create(['name' => 'Attic Server']);
    $this->viewer = User::factory()->create();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function libraryPageItem(Library $library, MediaItemType $type, string $title, array $attributes = []): MediaItem
{
    return MediaItem::factory()->for($library)->ofType($type)->create([
        'title' => $title,
        'title_sort' => $title,
        'thumb' => null,
        'art' => null,
        'plex_added_at' => '2024-05-12 10:00:00',
        ...$attributes,
    ]);
}

/**
 * A version of an item with files of the given sizes (bytes) and streams.
 *
 * @param  array<string, mixed>  $version
 * @param  list<int>  $sizes
 * @param  list<array<string, mixed>>  $streams
 */
function libraryPageVersion(MediaItem $item, array $version, array $sizes = [], array $streams = []): MediaVersion
{
    $created = MediaVersion::query()->create(['media_item_id' => $item->id, ...$version]);

    foreach ($sizes as $size) {
        MediaPart::query()->create(['media_version_id' => $created->id, 'media_item_id' => $item->id, 'size' => $size]);
    }

    foreach ($streams as $stream) {
        MediaStream::query()->create(['media_version_id' => $created->id, ...$stream]);
    }

    return $created;
}

/**
 * The titles of the listed items, in order.
 *
 * @return list<string>
 */
function libraryPageTitles(TestResponse $response): array
{
    return array_column($response->inertiaProps('items.data'), 'title');
}

/**
 * The number of queries a request runs.
 */
function libraryPageQueries(Closure $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

test('shows a library tab with its items as cards, the sort, table columns and filters', function () {
    $library = Library::factory()->for($this->server)->create(['title' => 'Movies']);
    $movie = libraryPageItem($library, MediaItemType::Movie, 'The Amber Harbor', ['title_sort' => 'Amber Harbor', 'year' => 1994]);
    libraryPageItem($library, MediaItemType::Movie, 'Birch Valley', ['year' => 2001]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('library/show')
        ->where('library', ['id' => $library->id, 'title' => 'Movies', 'type' => 'movie'])
        ->where('tabs', [['slug' => 'movies', 'label' => 'Movies', 'href' => "/libraries/{$library->id}/movies", 'active' => true]])
        ->where('tab', ['slug' => 'movies', 'type' => 'movie', 'label' => 'Movies'])
        ->where('total', 2)
        ->where('tabTotal', 2)
        ->where('sort', 'title')
        ->where('order', 'asc')
        ->where('mode', 'grid')
        ->where('sorts.0', ['value' => 'title', 'label' => 'Title'])
        ->where('columns.0', ['key' => 'title', 'label' => 'Title', 'sort' => 'title', 'align' => 'start'])
        ->where('columns.6', ['key' => 'size', 'label' => 'Size', 'sort' => 'size', 'align' => 'end'])
        ->where('filters.0', ['key' => 'year', 'label' => 'Year', 'kind' => 'range', 'unit' => null, 'step' => 1, 'selectedMin' => null, 'selectedMax' => null])
        ->where('filters.1', ['key' => 'genre', 'label' => 'Genre', 'kind' => 'options', 'selected' => [], 'searchable' => true])
        ->where('filters.2', ['key' => 'actor', 'label' => 'Actor', 'kind' => 'people', 'selected' => []])
        ->where('filters.5', ['key' => 'added', 'label' => 'Added', 'kind' => 'date-range', 'selectedFrom' => null, 'selectedTo' => null])
        ->where('activeFilterCount', 0)
        ->where('query', '')
        ->where('resetHref', "/libraries/{$library->id}/movies")
        ->where('views', [])
        ->where('letters.1', ['letter' => 'A', 'page' => 1])
        ->where('items.data.0', [
            'id' => $movie->id,
            'type' => 'movie',
            'title' => 'The Amber Harbor',
            'subtitle' => '1994',
            'href' => "/items/{$movie->id}",
            'thumbUrl' => null,
            'shape' => 'poster',
            'letter' => 'A',
            'cells' => [
                'title' => 'The Amber Harbor',
                'year' => '1994',
                'resolution' => null,
                'hdr' => null,
                'video' => null,
                'audio' => null,
                'size' => null,
                'added' => '2024-05-12',
            ],
        ])
        ->missing('facets'));
});

test('opens the first tab of a library and answers 404 for tabs the library does not have', function () {
    $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    $movies = Library::factory()->for($this->server)->create();

    $this->actingAs($this->viewer)->get(route('libraries.show', $shows))->assertInertia(fn (Assert $page) => $page
        ->where('tab.slug', 'shows')
        ->where('tabs', [
            ['slug' => 'shows', 'label' => 'Shows', 'href' => "/libraries/{$shows->id}/shows", 'active' => true],
            ['slug' => 'episodes', 'label' => 'Episodes', 'href' => "/libraries/{$shows->id}/episodes", 'active' => false],
        ]));
    $this->actingAs($this->viewer)->get(route('libraries.show', [$shows, 'episodes']))->assertOk();
    $this->actingAs($this->viewer)->get(route('libraries.show', [$movies, 'tracks']))->assertNotFound();
});

test('shows a library only to viewers it is visible to', function (array $library, string $viewer, bool $guestBrowsing, int $status) {
    app(Settings::class)->setGuestBrowsing($guestBrowsing);
    $visited = Library::factory()->for($this->server)->create($library);

    if ($viewer !== 'guest') {
        $this->actingAs($viewer === 'admin' ? User::factory()->admin()->create() : $this->viewer);
    }

    $this->get(route('libraries.show', $visited))->assertStatus($status);
})->with([
    'guest, guest browsing off' => [[], 'guest', false, 302],
    'guest, guest browsing on' => [[], 'guest', true, 200],
    'guest, library for users' => [['minimum_role' => MinimumRole::User], 'guest', true, 404],
    'user, library for users' => [['minimum_role' => MinimumRole::User], 'user', false, 200],
    'user, library for admins' => [['minimum_role' => MinimumRole::Admin], 'user', false, 404],
    'admin, library for admins' => [['minimum_role' => MinimumRole::Admin], 'admin', false, 200],
    'admin, sync off' => [['sync_enabled' => false], 'admin', false, 404],
]);

test('lists the viewer\'s saved views of the tab, and none for guests', function () {
    app(Settings::class)->setGuestBrowsing(true);
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    $other = SavedView::factory()->for($this->viewer)->for($library)->create(['item_type' => MediaItemType::Show, 'name' => 'Zany', 'query' => 'sort=year']);
    $first = SavedView::factory()->for($this->viewer)->for($library)->create(['item_type' => MediaItemType::Show, 'name' => 'Anime', 'query' => 'genre[]=Anime']);
    SavedView::factory()->for($this->viewer)->for($library)->create(['item_type' => MediaItemType::Episode, 'name' => 'Other tab']);
    SavedView::factory()->for($library)->create(['item_type' => MediaItemType::Show, 'name' => 'Someone else']);

    $this->actingAs($this->viewer)->get(route('libraries.show', $library))->assertInertia(fn (Assert $page) => $page->where('views', [
        ['id' => $first->id, 'name' => 'Anime', 'query' => 'genre[]=Anime'],
        ['id' => $other->id, 'name' => 'Zany', 'query' => 'sort=year'],
    ]));
    auth()->logout();
    $this->get(route('libraries.show', $library))->assertInertia(fn (Assert $page) => $page->where('views', null));
});

test('describes the best version in table cells, with the stored size of all files', function () {
    app(Settings::class)->setTimezone('Europe/Copenhagen');
    $library = Library::factory()->for($this->server)->create();
    $movie = libraryPageItem($library, MediaItemType::Movie, 'Amber Harbor', ['year' => 1994, 'plex_added_at' => '2024-05-11 22:30:00', 'total_size' => 3 * 1024 ** 3 + (int) (55.9 * 1024 ** 3)]);
    libraryPageVersion($movie, ['video_resolution' => '1080', 'video_codec' => 'h264', 'audio_codec' => 'ac3', 'audio_channels' => 6, 'bitrate' => 9000], [2 * 1024 ** 3, 1024 ** 3]);
    libraryPageVersion($movie, ['video_resolution' => '4k', 'hdr' => 'dolby_vision', 'video_codec' => 'hevc', 'audio_codec' => 'truehd', 'audio_channels' => 8, 'bitrate' => 60000], [(int) (55.9 * 1024 ** 3)]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library));

    $response->assertInertia(fn (Assert $page) => $page->where('items.data.0.cells', [
        'title' => 'Amber Harbor',
        'year' => '1994',
        'resolution' => '4K',
        'hdr' => 'Dolby Vision',
        'video' => 'HEVC',
        'audio' => 'TrueHD 7.1',
        'size' => '58.9 GB',
        'added' => '2024-05-12',
    ]));
});

test('shows episodes and tracks with their own table cells', function () {
    $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    $episode = libraryPageItem($shows, MediaItemType::Episode, 'Pilot', ['grandparent_title' => 'Quiet Harbor', 'parent_index' => 1, 'index' => 5, 'originally_available_at' => '2019-03-04', 'total_size' => 734 * 1024 ** 2]);
    libraryPageVersion($episode, ['video_resolution' => '720', 'video_codec' => 'h264', 'audio_codec' => 'aac', 'audio_channels' => 2], [734 * 1024 ** 2]);
    $music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create();
    $track = libraryPageItem($music, MediaItemType::Track, 'Paper Lanterns', ['grandparent_title' => 'Various Artists', 'original_title' => 'The Lanterns', 'parent_title' => 'Night Songs', 'duration' => 225000, 'total_size' => 30 * 1024 ** 2]);
    libraryPageVersion($track, ['audio_codec' => 'flac', 'bitrate' => 1411], [30 * 1024 ** 2]);

    $this->actingAs($this->viewer)->get(route('libraries.show', [$shows, 'episodes']))->assertInertia(fn (Assert $page) => $page
        ->where('items.data.0.cells', ['show' => 'Quiet Harbor', 'episode' => 'S01E05', 'title' => 'Pilot', 'aired' => '2019-03-04', 'resolution' => '720p', 'video' => 'H.264', 'audio' => 'AAC Stereo', 'size' => '734 MB'])
        ->where('items.data.0.shape', 'wide'));
    $this->actingAs($this->viewer)->get(route('libraries.show', [$music, 'tracks']))->assertInertia(fn (Assert $page) => $page
        ->where('items.data.0.cells', ['title' => 'Paper Lanterns', 'artist' => 'The Lanterns', 'album' => 'Night Songs', 'duration' => '3:45', 'format' => 'FLAC · 1,411 kb/s', 'size' => '30 MB', 'added' => '2024-05-12']));
});

test('shows and sorts by the stored total size on every tab', function (LibraryType $libraryType, string $tab, MediaItemType $type) {
    $library = Library::factory()->for($this->server)->ofType($libraryType)->create();
    libraryPageItem($library, $type, 'Amber Harbor', ['total_size' => 3 * 1024 ** 3]);
    libraryPageItem($library, $type, 'Birch Valley', ['total_size' => 512 * 1024 ** 2]);
    libraryPageItem($library, $type, 'Cedar Lane', ['total_size' => 40 * 1024 ** 3]);

    $ascending = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, $tab]).'?sort=size');
    $descending = $this->actingAs($this->viewer)->get(route('libraries.show', [$library, $tab]).'?sort=size&order=desc');

    expect(libraryPageTitles($ascending))->toBe(['Birch Valley', 'Amber Harbor', 'Cedar Lane'])
        ->and(libraryPageTitles($descending))->toBe(['Cedar Lane', 'Amber Harbor', 'Birch Valley'])
        ->and(array_map(fn (array $item): ?string => $item['cells']['size'], $ascending->inertiaProps('items.data')))->toBe(['512 MB', '3.0 GB', '40.0 GB'])
        ->and(array_values(array_filter($ascending->inertiaProps('columns'), fn (array $column): bool => $column['key'] === 'size')))
        ->toBe([['key' => 'size', 'label' => 'Size', 'sort' => 'size', 'align' => 'end']])
        ->and($ascending->inertiaProps('sort'))->toBe('size');
})->with([
    'movies' => [LibraryType::Movie, 'movies', MediaItemType::Movie],
    'shows' => [LibraryType::Show, 'shows', MediaItemType::Show],
    'episodes' => [LibraryType::Show, 'episodes', MediaItemType::Episode],
    'artists' => [LibraryType::Music, 'artists', MediaItemType::Artist],
    'albums' => [LibraryType::Music, 'albums', MediaItemType::Album],
    'tracks' => [LibraryType::Music, 'tracks', MediaItemType::Track],
]);

test('sorts by the chosen value and order, breaking ties by id', function (string $query, array $titles) {
    $library = Library::factory()->for($this->server)->create();
    libraryPageItem($library, MediaItemType::Movie, 'Cedar Lane', ['year' => 2010, 'plex_added_at' => '2024-01-01']);
    libraryPageItem($library, MediaItemType::Movie, 'Amber Harbor', ['year' => 2001, 'plex_added_at' => '2024-03-01']);
    libraryPageItem($library, MediaItemType::Movie, 'Birch Valley', ['year' => 2001, 'plex_added_at' => '2024-02-01']);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?'.$query);

    expect(libraryPageTitles($response))->toBe($titles);
})->with([
    'title' => ['', ['Amber Harbor', 'Birch Valley', 'Cedar Lane']],
    'title descending' => ['order=desc', ['Cedar Lane', 'Birch Valley', 'Amber Harbor']],
    'year, ties by id' => ['sort=year', ['Amber Harbor', 'Birch Valley', 'Cedar Lane']],
    'year descending, ties by id' => ['sort=year&order=desc', ['Cedar Lane', 'Birch Valley', 'Amber Harbor']],
    'added descending' => ['sort=added&order=desc', ['Amber Harbor', 'Birch Valley', 'Cedar Lane']],
    'unknown sort falls back to title' => ['sort=bogus', ['Amber Harbor', 'Birch Valley', 'Cedar Lane']],
]);

test('sorts episodes by show, season and episode, and tracks by their artist', function () {
    $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    libraryPageItem($shows, MediaItemType::Episode, 'Finale', ['grandparent_title' => 'Birch Valley', 'parent_index' => 2, 'index' => 1]);
    libraryPageItem($shows, MediaItemType::Episode, 'Second', ['grandparent_title' => 'Birch Valley', 'parent_index' => 1, 'index' => 2]);
    libraryPageItem($shows, MediaItemType::Episode, 'First', ['grandparent_title' => 'Birch Valley', 'parent_index' => 1, 'index' => 1]);
    libraryPageItem($shows, MediaItemType::Episode, 'Opening', ['grandparent_title' => 'Amber Harbor', 'parent_index' => 3, 'index' => 9]);
    $music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create();
    libraryPageItem($music, MediaItemType::Track, 'Guest Spot', ['grandparent_title' => 'Cobalt', 'original_title' => 'Amber Duo', 'parent_title' => 'Blue']);
    libraryPageItem($music, MediaItemType::Track, 'Own Song', ['grandparent_title' => 'Birch Band', 'parent_title' => 'Green']);

    $episodes = $this->actingAs($this->viewer)->get(route('libraries.show', [$shows, 'episodes']).'?sort=show');
    $tracks = $this->actingAs($this->viewer)->get(route('libraries.show', [$music, 'tracks']).'?sort=artist');

    expect(libraryPageTitles($episodes))->toBe(['Opening', 'First', 'Second', 'Finale'])
        ->and(libraryPageTitles($tracks))->toBe(['Guest Spot', 'Own Song']);
});

test('pages the items 60 at a time with scroll metadata', function () {
    $library = Library::factory()->for($this->server)->create();

    foreach (range(1, 61) as $number) {
        libraryPageItem($library, MediaItemType::Movie, sprintf('Movie %02d', $number));
    }

    $first = $this->actingAs($this->viewer)->get(route('libraries.show', $library));
    $second = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?page=2');
    $beyond = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?page=9');

    expect($first->inertiaProps('items.data'))->toHaveCount(60)
        ->and($first->viewData('page')['scrollProps']['items'])->toMatchArray(['pageName' => 'page', 'previousPage' => null, 'nextPage' => 2, 'currentPage' => 1])
        ->and(libraryPageTitles($second))->toBe(['Movie 61'])
        ->and($second->viewData('page')['scrollProps']['items'])->toMatchArray(['previousPage' => 1, 'nextPage' => null, 'currentPage' => 2])
        ->and($beyond->inertiaProps('items.data'))->toBe([])
        ->and($beyond->inertiaProps('total'))->toBe(61);
});

test('gives the page of each initial in the current title order', function (string $order, array $pages) {
    $library = Library::factory()->for($this->server)->create();
    libraryPageItem($library, MediaItemType::Movie, '7 Bridges');
    libraryPageItem($library, MediaItemType::Movie, 'The Zebra', ['title_sort' => 'Zebra']);
    libraryPageItem($library, MediaItemType::Movie, 'Bravo');
    libraryPageItem($library, MediaItemType::Movie, 'Élan', ['title_sort' => 'Élan']);

    foreach (range(1, 60) as $number) {
        libraryPageItem($library, MediaItemType::Movie, sprintf('Alpha %02d', $number));
    }

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?order='.$order);

    $letters = collect($response->inertiaProps('letters'))->pluck('page', 'letter');
    expect($letters->only(['#', 'A', 'B', 'C', 'Z'])->all())->toBe($pages)
        ->and($letters)->toHaveCount(27);
})->with([
    'ascending' => ['asc', ['#' => 1, 'A' => 1, 'B' => 2, 'C' => null, 'Z' => 2]],
    'descending' => ['desc', ['#' => 1, 'A' => 1, 'B' => 1, 'C' => null, 'Z' => 1]],
]);

test('marks each item with its initial and gives no letters unless sorted by title', function () {
    $library = Library::factory()->for($this->server)->create();
    libraryPageItem($library, MediaItemType::Movie, 'The Zebra', ['title_sort' => 'Zebra', 'year' => 2000]);
    libraryPageItem($library, MediaItemType::Movie, 'Élan', ['year' => 2001]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?sort=year');

    expect(array_column($response->inertiaProps('items.data'), 'letter'))->toBe(['Z', '#'])
        ->and($response->inertiaProps('letters'))->toBeNull();
});

test('gives the canonical query of the filters, sort and mode, and a reset link without them', function () {
    $library = Library::factory()->for($this->server)->create();

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?mode=table&order=desc&genre[]=Science%20Fiction&genre[]=Drama&genre[]=Drama&bogus=1&sort=year&page=2&year_max=2001');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('query', 'year_max=2001&genre[]=Drama&genre[]=Science%20Fiction&sort=year&order=desc&mode=table')
        ->where('activeFilterCount', 2)
        ->where('filters.1.selected', ['Drama', 'Science Fiction'])
        ->where('filters.0.selectedMax', 2001)
        ->where('mode', 'table')
        ->where('resetHref', "/libraries/{$library->id}/movies"));
});

test('ignores invalid filter values', function (string $query) {
    $library = Library::factory()->for($this->server)->create();
    libraryPageItem($library, MediaItemType::Movie, 'Amber Harbor', ['year' => 1994]);

    $response = $this->actingAs($this->viewer)->get(route('libraries.show', $library).'?'.$query);

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('activeFilterCount', 0)->where('total', 1)->where('query', ''));
})->with([
    'unknown resolution' => ['resolution[]=9k'],
    'unknown HDR kind' => ['hdr[]=hdr11'],
    'text as a number' => ['year_min=abc'],
    'negative number' => ['size_min=-5'],
    'impossible date' => ['added_from=2024-13-45'],
    'date in another format' => ['added_to=12/05/2024'],
    'toggle not 1' => ['lossless=yes'],
    'nested arrays' => ['genre[0][]=Drama'],
    'empty person' => ['actor[]='],
    'person name over 255 characters' => ['director[]='.str_repeat('a', 256)],
    'unknown sort and order' => ['sort=bogus&order=sideways&mode=list'],
]);

test('runs the same number of queries however many items and versions a page lists', function () {
    $library = Library::factory()->for($this->server)->create();
    $visit = fn () => $this->actingAs($this->viewer)->get(route('libraries.show', $library));
    $addMovies = function (int $count) use ($library): void {
        foreach (range(1, $count) as $number) {
            $movie = libraryPageItem($library, MediaItemType::Movie, "Movie {$number}");
            libraryPageVersion($movie, ['video_resolution' => '1080'], [1024 ** 3]);
            libraryPageVersion($movie, ['video_resolution' => '4k'], [1024 ** 3, 1024 ** 3]);
        }
    };

    $addMovies(2);
    $few = libraryPageQueries($visit);
    $addMovies(20);
    $many = libraryPageQueries($visit);

    expect($many)->toBe($few);
});
