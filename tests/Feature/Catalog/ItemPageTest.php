<?php

use App\Contracts\ServerItemStream;
use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemExternalId;
use App\Models\MediaItemPerson;
use App\Models\MediaItemTag;
use App\Models\MediaPart;
use App\Models\MediaServer;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->server = MediaServer::factory()->create(['name' => 'Attic Server']);
    $this->viewer = User::factory()->create();
});

/**
 * @param  array<string, mixed>  $attributes
 */
function itemPageItem(Library $library, MediaItemType $type, array $attributes = []): MediaItem
{
    return MediaItem::factory()->for($library)->ofType($type)->create(['plex_added_at' => '2024-05-12 10:00:00', ...$attributes]);
}

/**
 * Genres, external IDs (provider => ID) and people ([kind, name, role]) of an item, stored in the given order.
 *
 * @param  list<string>  $genres
 * @param  array<string, string>  $ids
 * @param  list<array{0: string, 1: string, 2?: string}>  $people
 */
function itemPageDetails(MediaItem $item, array $genres = [], array $ids = [], array $people = []): void
{
    foreach ($genres as $genre) {
        MediaItemTag::query()->create(['media_item_id' => $item->id, 'kind' => 'genre', 'value' => $genre]);
    }

    foreach ($ids as $provider => $value) {
        MediaItemExternalId::query()->create(['media_item_id' => $item->id, 'provider' => $provider, 'value' => $value]);
    }

    $positions = [];

    foreach ($people as $person) {
        $positions[$person[0]] = ($positions[$person[0]] ?? -1) + 1;
        MediaItemPerson::query()->create(['media_item_id' => $item->id, 'kind' => $person[0], 'name' => $person[1], 'role' => $person[2] ?? null, 'position' => $positions[$person[0]]]);
    }
}

/**
 * A version of an item with its files and streams, stored in the given order.
 *
 * @param  array<string, mixed>  $version
 * @param  list<array<string, mixed>>  $parts
 * @param  list<array<string, mixed>>  $streams
 */
function itemPageVersion(MediaItem $item, array $version, array $parts = [], array $streams = []): MediaVersion
{
    $created = MediaVersion::query()->create(['media_item_id' => $item->id, ...$version]);

    foreach ($parts as $part) {
        MediaPart::query()->create(['media_version_id' => $created->id, 'media_item_id' => $item->id, ...$part]);
    }

    foreach ($streams as $stream) {
        MediaStream::query()->create(['media_version_id' => $created->id, ...$stream]);
    }

    return $created;
}

/**
 * "The Synthetic Signal": a 4K Dolby Vision version with every kind of stream, and a 1080p version in two
 * files whose streams were never read.
 *
 * @return array{0: MediaItem, 1: MediaVersion, 2: MediaVersion}
 */
function itemPageMovie(Library $library): array
{
    $movie = itemPageItem($library, MediaItemType::Movie, [
        'title' => 'The Synthetic Signal',
        'original_title' => 'Le Signal Synthétique',
        'summary' => 'A courier carries a made-up message.',
        'year' => 2019,
        'duration' => 7_440_000,
        'content_rating' => 'PG-13',
        'audience_rating' => 7.4,
        'studio' => 'Imaginary Pictures',
    ]);
    itemPageDetails($movie, ['Drama', 'Mystery', 'Thriller', 'Crime'], ['tmdb' => '91101', 'imdb' => 'tt0001101', 'tvdb' => '81101']);
    $uhd = itemPageVersion($movie, [
        'video_resolution' => '4k', 'width' => 3840, 'height' => 1606, 'video_codec' => 'hevc', 'video_profile' => 'main 10',
        'video_frame_rate' => '24p', 'hdr' => 'dolby_vision', 'audio_codec' => 'truehd', 'audio_channels' => 8, 'bitrate' => 66000, 'container' => 'mkv',
    ], [['file' => '/media/movies/The Synthetic Signal (2019)/The Synthetic Signal (2019).mkv', 'size' => 58_900_000_000]], [
        ['stream_type' => ServerItemStream::VIDEO, 'codec' => 'hevc', 'profile' => 'main 10', 'bitrate' => 61_200, 'frame_rate' => 23.976, 'is_default' => true, 'extended_display_title' => '4K DoVi/HDR10 (HEVC Main 10)'],
        ['stream_type' => ServerItemStream::SUBTITLE, 'codec' => 'pgs', 'title' => 'Forced', 'language' => 'English', 'language_code' => 'eng', 'is_default' => true, 'is_forced' => true],
        ['stream_type' => ServerItemStream::AUDIO, 'codec' => 'truehd', 'channels' => 8, 'bitrate' => 4_500, 'language' => 'English', 'language_code' => 'eng', 'is_default' => true, 'extended_display_title' => 'English (TrueHD 7.1 Atmos)'],
        ['stream_type' => ServerItemStream::SUBTITLE, 'codec' => 'srt', 'title' => 'English SDH', 'language' => 'English', 'language_code' => 'eng'],
        ['stream_type' => ServerItemStream::AUDIO, 'codec' => 'aac', 'channels' => 2, 'bitrate' => 128, 'title' => "Director's Commentary", 'language' => 'English', 'language_code' => 'eng'],
        ['stream_type' => ServerItemStream::SUBTITLE, 'codec' => 'srt', 'language_code' => 'dan', 'is_external' => true, 'is_hearing_impaired' => true],
    ]);
    $hd = itemPageVersion($movie, [
        'video_resolution' => '1080', 'width' => 1920, 'height' => 800, 'video_codec' => 'h264', 'video_profile' => 'high',
        'video_frame_rate' => '24p', 'audio_codec' => 'ac3', 'audio_channels' => 6, 'bitrate' => 8_500, 'container' => 'mp4',
    ], [
        ['file' => '/media/movies/The Synthetic Signal (2019)/Part 1.mp4', 'size' => 3_000_000_000],
        ['file' => '/media/movies/The Synthetic Signal (2019)/Part 2.mp4', 'size' => 4_500_000_000],
    ]);

    return [$movie, $uhd, $hd];
}

/**
 * "Quiet Orchard" with Season 2 (episode 5 in 1080p and 4K, episode 6 in 720p and 1080p) and a season 1 and a
 * specials season without episodes.
 *
 * @return array{show: MediaItem, season: MediaItem, episode: MediaItem, second: MediaItem, seasons: list<MediaItem>}
 */
function itemPageShow(Library $library): array
{
    $show = itemPageItem($library, MediaItemType::Show, [
        'title' => 'Quiet Orchard', 'year' => 2019, 'content_rating' => 'TV-14', 'studio' => 'Placeholder Network', 'leaf_count' => 31, 'audience_rating' => null,
    ]);
    itemPageDetails($show, ['Drama', 'Mystery'], ['tmdb' => '62101', 'imdb' => 'tt0002101', 'tvdb' => '72101']);
    $seasonFields = ['parent_rating_key' => $show->rating_key, 'parent_title' => 'Quiet Orchard', 'year' => null, 'art' => null];
    $season = itemPageItem($library, MediaItemType::Season, ['title' => 'Season 2', 'index' => 2, ...$seasonFields]);
    $specials = itemPageItem($library, MediaItemType::Season, ['title' => 'Specials', 'index' => 0, ...$seasonFields]);
    $first = itemPageItem($library, MediaItemType::Season, ['title' => 'Season 1', 'index' => 1, ...$seasonFields]);
    $episodeFields = ['parent_rating_key' => $season->rating_key, 'grandparent_rating_key' => $show->rating_key, 'grandparent_title' => 'Quiet Orchard', 'parent_index' => 2, 'year' => 2021, 'art' => null];
    $second = itemPageItem($library, MediaItemType::Episode, ['title' => 'Episode 6', 'index' => 6, 'thumb' => null, ...$episodeFields]);
    $episode = itemPageItem($library, MediaItemType::Episode, [
        'title' => 'Pilot Light', 'index' => 5, 'summary' => 'The orchard wakes up.', 'originally_available_at' => '2021-03-01', 'duration' => 2_520_000, ...$episodeFields,
    ]);
    itemPageDetails($episode, ids: ['tmdb' => '32125', 'imdb' => 'tt0002125', 'tvdb' => '42125']);
    itemPageVersion($episode, ['video_resolution' => '1080', 'video_codec' => 'h264', 'audio_codec' => 'aac', 'audio_channels' => 2, 'container' => 'mkv']);
    itemPageVersion($episode, ['video_resolution' => '4k', 'hdr' => 'hdr10', 'video_codec' => 'hevc', 'audio_codec' => 'eac3', 'audio_channels' => 6, 'container' => 'mkv']);
    itemPageVersion($second, ['video_resolution' => '720', 'bitrate' => 9_000]);
    itemPageVersion($second, ['video_resolution' => '1080', 'bitrate' => 4_000]);

    return ['show' => $show, 'season' => $season, 'episode' => $episode, 'second' => $second, 'seasons' => [$specials, $first, $season]];
}

/**
 * "Imaginary Tunes" by "The Placeholder Band" on two discs, with a guest singer on disc 2.
 *
 * @return array{artist: MediaItem, album: MediaItem, tracks: list<MediaItem>}
 */
function itemPageAlbum(Library $library): array
{
    $artist = itemPageItem($library, MediaItemType::Artist, ['title' => 'The Placeholder Band']);
    $album = itemPageItem($library, MediaItemType::Album, [
        'title' => 'Imaginary Tunes', 'parent_rating_key' => $artist->rating_key, 'parent_title' => 'The Placeholder Band', 'year' => 2020, 'studio' => 'Fake Records', 'art' => null,
    ]);
    itemPageDetails($album, ['Rock', 'Indie'], ['mbid' => '00000000-0000-4000-8000-000000003111']);
    $trackFields = ['parent_rating_key' => $album->rating_key, 'grandparent_rating_key' => $artist->rating_key, 'parent_title' => 'Imaginary Tunes', 'grandparent_title' => 'The Placeholder Band', 'duration' => 225_000, 'art' => null];
    $tracks = [
        itemPageItem($library, MediaItemType::Track, ['title' => 'Guest Spot', 'original_title' => 'A Guest Singer', 'parent_index' => 2, 'index' => 1, ...$trackFields]),
        itemPageItem($library, MediaItemType::Track, ['title' => 'Second Song', 'parent_index' => 1, 'index' => 2, ...$trackFields]),
        itemPageItem($library, MediaItemType::Track, ['title' => 'First Track', 'original_title' => 'The Placeholder Band', 'parent_index' => 1, 'index' => 1, ...$trackFields]),
    ];

    foreach ($tracks as $track) {
        itemPageVersion($track, ['audio_codec' => 'flac', 'audio_channels' => 2, 'bitrate' => 1_411, 'container' => 'flac', 'duration' => 225_000], [['file' => "/media/music/{$track->title}.flac", 'size' => 22_000_000]]);
    }

    return ['artist' => $artist, 'album' => $album, 'tracks' => $tracks];
}

/**
 * The number of queries one visit of the page runs.
 */
function itemPageQueries(Closure $visit): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $visit();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

test('shows a movie with its key facts, links and every version in one media table', function () {
    $library = Library::factory()->for($this->server)->create(['title' => 'Movies']);
    [$movie, $uhd, $hd] = itemPageMovie($library);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $movie));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('items/show')
        ->where('item', [
            'id' => $movie->id,
            'type' => 'movie',
            'title' => 'The Synthetic Signal',
            'originalTitle' => 'Le Signal Synthétique',
            'summary' => 'A courier carries a made-up message.',
            'thumbUrl' => "/artwork/{$movie->id}/thumb?width=640",
            'artUrl' => "/artwork/{$movie->id}/art?width=1920",
            'shape' => 'poster',
            'meta' => ['2019', '2 h 4 min', 'PG-13', 'Drama, Mystery, Thriller'],
            'meta2' => ['Audience rating 7.4', 'Imaginary Pictures', 'Added 2024-05-12'],
            'highlights' => ['4K', 'Dolby Vision', 'TrueHD Atmos 7.1', '2 versions'],
            'links' => [
                ['label' => 'TMDB', 'url' => 'https://www.themoviedb.org/movie/91101'],
                ['label' => 'IMDb', 'url' => 'https://www.imdb.com/title/tt0001101/'],
            ],
        ])
        ->where('library', ['id' => $library->id, 'title' => 'Movies', 'href' => "/libraries/{$library->id}"])
        ->where('breadcrumbs', [
            ['title' => 'Movies', 'href' => "/libraries/{$library->id}"],
            ['title' => 'The Synthetic Signal', 'href' => "/items/{$movie->id}"],
        ])
        ->where('versions', [
            [
                'id' => $uhd->id,
                'number' => 1,
                'label' => '4K · MKV · 58.9 GB',
                'streams' => [
                    ['kind' => 'video', 'label' => 'Video', 'codec' => 'HEVC Main 10', 'details' => '3840×1606 · Dolby Vision, HDR10 · 23.976 fps · 61.2 Mb/s', 'language' => null, 'flags' => ['default']],
                    ['kind' => 'audio', 'label' => 'Audio', 'codec' => 'TrueHD Atmos', 'details' => '7.1 · 4,500 kb/s', 'language' => 'English', 'flags' => ['default']],
                    ['kind' => 'audio', 'label' => 'Audio', 'codec' => 'AAC', 'details' => 'Stereo · 128 kb/s', 'language' => 'English', 'flags' => ['commentary']],
                    ['kind' => 'subtitle', 'label' => 'Subtitles', 'codec' => 'PGS', 'details' => null, 'language' => 'English', 'flags' => ['default', 'forced']],
                    ['kind' => 'subtitle', 'label' => 'Subtitles', 'codec' => 'SRT', 'details' => 'English SDH', 'language' => 'English', 'flags' => ['SDH']],
                    ['kind' => 'subtitle', 'label' => 'Subtitles', 'codec' => 'SRT', 'details' => null, 'language' => 'dan', 'flags' => ['SDH', 'external']],
                ],
                'files' => null,
            ],
            [
                'id' => $hd->id,
                'number' => 2,
                'label' => '1080p · MP4 · 7.5 GB',
                'streams' => [
                    ['kind' => 'video', 'label' => 'Video', 'codec' => 'H.264 High', 'details' => '1920×800 · 24p', 'language' => null, 'flags' => []],
                    ['kind' => 'audio', 'label' => 'Audio', 'codec' => 'AC3', 'details' => '5.1', 'language' => null, 'flags' => []],
                ],
                'files' => null,
            ],
        ])
        ->where('availableOn', [])
        ->where('children', null)
        ->where('people', ['cast' => [], 'crew' => []])
        ->where('canSeeFiles', false));
});

test('shows the exact frame rate of a video stream without trailing zeros, else the version\'s label', function (?float $frameRate, string $details) {
    $movie = itemPageItem(Library::factory()->for($this->server)->create(), MediaItemType::Movie);
    itemPageVersion($movie, ['video_frame_rate' => 'PAL'], [], [['stream_type' => ServerItemStream::VIDEO, 'codec' => 'h264', 'frame_rate' => $frameRate]]);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $movie));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('versions.0.streams.0.details', $details));
})->with([
    'fractional' => [29.97, '29.97 fps'],
    'whole' => [25.0, '25 fps'],
    'unknown' => [null, 'PAL'],
]);

test('shows admins the files of each version', function () {
    [$movie] = itemPageMovie(Library::factory()->for($this->server)->create());

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $movie));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('canSeeFiles', true)
        ->where('versions.0.files', [['path' => '/media/movies/The Synthetic Signal (2019)/The Synthetic Signal (2019).mkv', 'size' => '58.9 GB']])
        ->where('versions.1.files', [
            ['path' => '/media/movies/The Synthetic Signal (2019)/Part 1.mp4', 'size' => '3.0 GB'],
            ['path' => '/media/movies/The Synthetic Signal (2019)/Part 2.mp4', 'size' => '4.5 GB'],
        ]));
});

test('lists at most 40 actors with their characters, then directors and writers', function () {
    $movie = itemPageItem(Library::factory()->for($this->server)->create(), MediaItemType::Movie);
    $extras = array_map(fn (int $number): array => ['actor', "Extra Number {$number}"], range(3, 41));
    itemPageDetails($movie, people: [
        ['writer', 'Eli Madeup'],
        ['actor', 'Ada Placeholder', 'The Courier'],
        ['actor', 'Cher'],
        ...$extras,
        ['director', 'Dana  Fictional '],
    ]);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $movie));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('people.cast', 40)
        ->where('people.cast.0', ['name' => 'Ada Placeholder', 'role' => 'The Courier', 'initials' => 'AP'])
        ->where('people.cast.1', ['name' => 'Cher', 'role' => null, 'initials' => 'C'])
        ->where('people.cast.39.name', 'Extra Number 40')
        ->where('people.crew', [
            ['name' => 'Dana  Fictional ', 'job' => 'Director', 'initials' => 'DF'],
            ['name' => 'Eli Madeup', 'job' => 'Writer', 'initials' => 'EM'],
        ]));
});

test('shows a show with its seasons in order and only children of its own library', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['title' => 'TV Shows']);
    ['show' => $show, 'seasons' => $seasons] = itemPageShow($library);
    itemPageItem(Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(), MediaItemType::Season, ['parent_rating_key' => $show->rating_key]);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $show));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('item.meta', ['2019', 'TV-14', 'Drama, Mystery'])
        ->where('item.meta2', ['Placeholder Network', 'Added 2024-05-12'])
        ->where('item.highlights', ['3 seasons', '31 episodes'])
        ->where('item.links', [
            ['label' => 'TMDB', 'url' => 'https://www.themoviedb.org/tv/62101'],
            ['label' => 'IMDb', 'url' => 'https://www.imdb.com/title/tt0002101/'],
            ['label' => 'TVDB', 'url' => 'https://www.thetvdb.com/dereferrer/series/72101'],
        ])
        ->where('children.layout', 'grid')
        ->where('children.title', 'Seasons')
        ->where('children.items', fn ($items): bool => collect($items)->pluck('id')->all() === array_map(fn (MediaItem $season): int => $season->id, $seasons))
        ->where('children.items.0.href', "/items/{$seasons[0]->id}")
        ->where('versions', []));
});

test('shows a season with its episodes as rows, falling back to the show backdrop', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['title' => 'TV Shows']);
    ['show' => $show, 'season' => $season, 'episode' => $episode, 'second' => $second] = itemPageShow($library);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $season));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('item.artUrl', "/artwork/{$show->id}/art?width=1920")
        ->where('item.meta', ['Quiet Orchard', '2 episodes', '2021'])
        ->where('item.links', [['label' => 'TMDB', 'url' => 'https://www.themoviedb.org/tv/62101/season/2']])
        ->where('breadcrumbs', [
            ['title' => 'TV Shows', 'href' => "/libraries/{$library->id}"],
            ['title' => 'Quiet Orchard', 'href' => "/items/{$show->id}"],
            ['title' => 'Season 2', 'href' => "/items/{$season->id}"],
        ])
        ->where('children', [
            'layout' => 'episodes',
            'title' => 'Episodes',
            'items' => [
                [
                    'id' => $episode->id,
                    'href' => "/items/{$episode->id}",
                    'number' => 'E05',
                    'title' => 'Pilot Light',
                    'summary' => 'The orchard wakes up.',
                    'aired' => '2021-03-01',
                    'duration' => '42 min',
                    'thumbUrl' => "/artwork/{$episode->id}/thumb?width=320",
                    'highlights' => ['4K', 'HDR10'],
                ],
                [
                    'id' => $second->id,
                    'href' => "/items/{$second->id}",
                    'number' => 'E06',
                    'title' => 'Episode 6',
                    'summary' => null,
                    'aired' => null,
                    'duration' => null,
                    'thumbUrl' => null,
                    'highlights' => ['1080p'],
                ],
            ],
        ]));
});

test('shows an episode with its number, show links and the show backdrop', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['title' => 'TV Shows']);
    ['show' => $show, 'season' => $season, 'episode' => $episode] = itemPageShow($library);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $episode));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('item.shape', 'wide')
        ->where('item.artUrl', "/artwork/{$show->id}/art?width=1920")
        ->where('item.meta', ['Quiet Orchard', 'S02E05', '2021-03-01', '42 min'])
        ->where('item.highlights', ['4K', 'HDR10', 'E-AC3 5.1', '2 versions'])
        ->where('item.links', [
            ['label' => 'TMDB', 'url' => 'https://www.themoviedb.org/tv/62101/season/2/episode/5'],
            ['label' => 'IMDb', 'url' => 'https://www.imdb.com/title/tt0002125/'],
            ['label' => 'TVDB', 'url' => 'https://www.thetvdb.com/dereferrer/episode/42125'],
        ])
        ->where('breadcrumbs', [
            ['title' => 'TV Shows', 'href' => "/libraries/{$library->id}"],
            ['title' => 'Quiet Orchard', 'href' => "/items/{$show->id}"],
            ['title' => 'Season 2', 'href' => "/items/{$season->id}"],
            ['title' => 'Pilot Light', 'href' => "/items/{$episode->id}"],
        ])
        ->has('versions', 2)
        ->where('children', null));
});

test('shows an artist with albums by year, then title, undated last, captioned by year', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create();
    $artist = itemPageItem($library, MediaItemType::Artist, ['title' => 'The Placeholder Band']);
    itemPageDetails($artist, ['Rock', 'Pop'], ['mbid' => '00000000-0000-4000-8000-000000003101']);
    $album = fn (string $title, ?int $year): MediaItem => itemPageItem($library, MediaItemType::Album, ['title' => $title, 'title_sort' => $title, 'year' => $year, 'parent_rating_key' => $artist->rating_key, 'parent_title' => $artist->title]);
    $later = $album('Later Album', 2021);
    $undated = $album('Undated Demos', null);
    $tunes = $album('Imaginary Tunes', 2020);
    $bSide = $album('B Side', 2020);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $artist));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('item.shape', 'round')
        ->where('item.meta', ['Rock, Pop', '4 albums'])
        ->where('item.highlights', [])
        ->where('item.links', [['label' => 'MusicBrainz', 'url' => 'https://musicbrainz.org/artist/00000000-0000-4000-8000-000000003101']])
        ->where('children.title', 'Albums')
        ->where('children.items', fn ($items): bool => collect($items)->pluck('id')->all() === [$bSide->id, $tunes->id, $later->id, $undated->id]
            && collect($items)->pluck('subtitle')->all() === ['2020', '2020', '2021', null]));
});

test('shows an album with its tracks grouped by disc', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['title' => 'Music']);
    ['album' => $album, 'tracks' => [$guest, $second, $first]] = itemPageAlbum($library);
    $track = fn (MediaItem $track, int $number, ?string $artist): array => [
        'id' => $track->id,
        'href' => "/items/{$track->id}",
        'number' => $number,
        'title' => $track->title,
        'artist' => $artist,
        'duration' => '3:45',
        'format' => 'FLAC · 1,411 kb/s',
    ];

    $response = $this->actingAs($this->viewer)->get(route('items.show', $album));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('item.shape', 'square')
        ->where('item.meta', ['The Placeholder Band', '2020', '3 tracks', '11 min'])
        ->where('item.meta2', ['Rock, Indie', 'Fake Records', 'Added 2024-05-12'])
        ->where('item.highlights', ['FLAC'])
        ->where('item.links', [['label' => 'MusicBrainz', 'url' => 'https://musicbrainz.org/release-group/00000000-0000-4000-8000-000000003111']])
        ->where('children', [
            'layout' => 'tracks',
            'title' => 'Tracks',
            'discs' => [
                ['number' => 1, 'tracks' => [$track($first, 1, null), $track($second, 2, null)]],
                ['number' => 2, 'tracks' => [$track($guest, 1, 'A Guest Singer')]],
            ],
        ])
        ->where('versions', []));
});

test('shows the tracks of a single disc album as one group without a number', function () {
    ['album' => $album, 'tracks' => [$guest]] = itemPageAlbum(Library::factory()->for($this->server)->ofType(LibraryType::Music)->create());
    $guest->delete();

    $response = $this->actingAs($this->viewer)->get(route('items.show', $album));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('children.discs', 1)
        ->where('children.discs.0.number', null)
        ->has('children.discs.0.tracks', 2));
});

test('shows a track with its artist, album and one audio row from its version', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['title' => 'Music']);
    ['artist' => $artist, 'album' => $album, 'tracks' => [$guest]] = itemPageAlbum($library);
    itemPageDetails($guest, ids: ['mbid' => '00000000-0000-4000-8000-000000003122']);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $guest));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('item.originalTitle', null)
        ->where('item.artUrl', "/artwork/{$artist->id}/art?width=1920")
        ->where('item.meta', ['A Guest Singer', 'Imaginary Tunes', '3:45'])
        ->where('item.highlights', ['FLAC'])
        ->where('item.links', [])
        ->where('breadcrumbs', [
            ['title' => 'Music', 'href' => "/libraries/{$library->id}"],
            ['title' => 'The Placeholder Band', 'href' => "/items/{$artist->id}"],
            ['title' => 'Imaginary Tunes', 'href' => "/items/{$album->id}"],
            ['title' => 'Guest Spot', 'href' => "/items/{$guest->id}"],
        ])
        ->where('versions', [[
            'id' => $guest->versions()->sole()->id,
            'number' => 1,
            'label' => 'FLAC · 22 MB',
            'streams' => [['kind' => 'audio', 'label' => 'Audio', 'codec' => 'FLAC', 'details' => 'Stereo · 1,411 kb/s', 'language' => null, 'flags' => []]],
            'files' => null,
        ]]));
});

test('lists the copies of a title on every server in libraries the viewer may see', function () {
    $cellar = MediaServer::factory()->create(['name' => 'Cellar Server']);
    $mergeKey = ['merge_key' => 'movie:tmdb:91101'];
    $here = itemPageItem(Library::factory()->for($this->server)->create(['title' => 'Movies']), MediaItemType::Movie, $mergeKey);
    $there = itemPageItem(Library::factory()->for($cellar)->create(['title' => 'Films']), MediaItemType::Movie, $mergeKey);
    itemPageItem(Library::factory()->for($cellar)->create(['minimum_role' => MinimumRole::Admin]), MediaItemType::Movie, $mergeKey);
    itemPageItem(Library::factory()->for($cellar)->create(['sync_enabled' => false]), MediaItemType::Movie, $mergeKey);
    itemPageItem(Library::factory()->for($cellar)->create(), MediaItemType::Movie, ['merge_key' => 'movie:tmdb:91102']);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $there));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('availableOn', [
        ['itemId' => $here->id, 'href' => "/items/{$here->id}", 'serverName' => 'Attic Server', 'libraryTitle' => 'Movies', 'current' => false],
        ['itemId' => $there->id, 'href' => "/items/{$there->id}", 'serverName' => 'Cellar Server', 'libraryTitle' => 'Films', 'current' => true],
    ]));
});

test('lists no copies when the others are in libraries the viewer may not see', function () {
    $mergeKey = ['merge_key' => 'movie:tmdb:91101'];
    $movie = itemPageItem(Library::factory()->for($this->server)->create(), MediaItemType::Movie, $mergeKey);
    itemPageItem(Library::factory()->for($this->server)->create(['minimum_role' => MinimumRole::Admin]), MediaItemType::Movie, $mergeKey);

    $response = $this->actingAs($this->viewer)->get(route('items.show', $movie));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('availableOn', []));
});

test('answers 404 for items in libraries the viewer may not see', function (array $library, string $viewer) {
    app(Settings::class)->setGuestBrowsing(true);
    $movie = itemPageItem(Library::factory()->for($this->server)->create($library), MediaItemType::Movie);
    $user = match ($viewer) {
        'guest' => null,
        'user' => $this->viewer,
        'admin' => User::factory()->admin()->create(),
    };

    $response = ($user === null ? $this : $this->actingAs($user))->get(route('items.show', $movie));

    $response->assertNotFound();
})->with([
    'admin library, user' => [['minimum_role' => MinimumRole::Admin], 'user'],
    'user library, guest' => [['minimum_role' => MinimumRole::User], 'guest'],
    'sync turned off, admin' => [['sync_enabled' => false], 'admin'],
]);

test('sends guests to the login page when guest browsing is off', function () {
    $movie = itemPageItem(Library::factory()->for($this->server)->create(), MediaItemType::Movie);

    $response = $this->get(route('items.show', $movie));

    $response->assertRedirect(route('login'));
});

test('runs the same number of queries however many children and versions an item has', function () {
    $library = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    ['season' => $season, 'episode' => $episode] = itemPageShow($library);
    $this->actingAs($this->viewer)->get(route('items.show', $season))->assertOk();
    $visitSeason = fn () => $this->get(route('items.show', $season))->assertOk();
    $visitEpisode = fn () => $this->get(route('items.show', $episode))->assertOk();
    $before = [itemPageQueries($visitSeason), itemPageQueries($visitEpisode)];
    foreach (range(7, 12) as $number) {
        $more = itemPageItem($library, MediaItemType::Episode, ['index' => $number, 'parent_rating_key' => $season->rating_key]);
        itemPageVersion($more, ['video_resolution' => '1080'], [['file' => "/media/{$number}.mkv"]], [['stream_type' => ServerItemStream::VIDEO]]);
        itemPageVersion($episode, ['video_resolution' => '720'], [['file' => "/media/extra-{$number}.mkv"]], [['stream_type' => ServerItemStream::AUDIO]]);
    }

    $after = [itemPageQueries($visitSeason), itemPageQueries($visitEpisode)];

    expect($after)->toBe($before);
});
