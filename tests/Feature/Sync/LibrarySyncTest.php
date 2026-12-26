<?php

use App\Contracts\MediaServerException;
use App\Enums\LibraryType;
use App\Enums\SyncKind;
use App\Enums\SyncPhase;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Jobs\RunSyncStep;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemExternalId;
use App\Models\MediaItemPerson;
use App\Models\MediaItemTag;
use App\Models\MediaPart;
use App\Models\MediaServer;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use App\Models\SyncRun;
use App\Services\Sync\LibrarySync;
use App\Services\Sync\SyncStarter;
use App\Services\Sync\TotalSizes;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Fixtures\plex\PlexFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00'));
    $this->server = MediaServer::factory()->create([
        'name' => 'Attic Server',
        'base_url' => 'http://plex-attic.test:32400',
        'access_token' => 'synthetic-sync-token',
    ]);
});

/**
 * Fakes the movie section (key 1) of a server: one list page of four movies and their full metadata.
 *
 * @param  array<string, mixed>  $overrides  stubs that answer before the default ones (or replace them by URL);
 *                                           a stub that returns null leaves the answer to the next one
 */
function fakeSyncMovies(string $baseUrl, array $overrides = []): void
{
    Http::fake($overrides + [
        PlexFixtures::listUrl($baseUrl, '1', 1) => PlexFixtures::response('sync/movies'),
        "{$baseUrl}/library/metadata/*" => PlexFixtures::metadataFor('sync/movies-metadata'),
    ]);
}

/**
 * The movie list without movie 1104, as if paging had missed it or the server had deleted it.
 */
function moviesWithout1104(): PromiseInterface
{
    $movies = PlexFixtures::json('sync/movies')['MediaContainer']['Metadata'];

    return PlexFixtures::response('sync/movies', ['Metadata' => array_slice($movies, 0, 3), 'size' => 3, 'totalSize' => 3]);
}

/**
 * A synthetic movie as Plex lists it and returns its details (rating key 5000 + $number).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function syntheticMovie(int $number, array $overrides = []): array
{
    $ratingKey = (string) (5000 + $number);

    return [
        'ratingKey' => $ratingKey,
        'key' => "/library/metadata/{$ratingKey}",
        'guid' => "plex://movie/5f0000000000000000000{$ratingKey}",
        'type' => 'movie',
        'title' => "Synthetic Movie {$number}",
        'addedAt' => 1700000000 + $number,
        'updatedAt' => 1766660000,
        'Guid' => [['id' => "tmdb://{$ratingKey}"]],
        ...$overrides,
    ];
}

/**
 * Fakes a movie section (key 1) that pages $movies by X-Plex-Container-Start and -Size like Plex and answers
 * the details of the ones it still has (404 when it has none). Later changes to $movies show in its answers.
 *
 * @param  list<array<string, mixed>>  $movies
 */
function fakeMovieSection(string $baseUrl, array &$movies): void
{
    Http::fake([
        "{$baseUrl}/library/sections/1/all*" => function (Request $request) use (&$movies): PromiseInterface {
            $start = (int) $request['X-Plex-Container-Start'];
            $page = array_slice($movies, $start, (int) $request['X-Plex-Container-Size']);

            return Http::response(['MediaContainer' => ['size' => count($page), 'totalSize' => count($movies), 'offset' => $start, 'librarySectionID' => 1, 'Metadata' => $page]]);
        },
        "{$baseUrl}/library/metadata/*" => function (Request $request) use (&$movies): PromiseInterface {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $keys = explode(',', substr($path, strrpos($path, '/') + 1));
            $found = array_values(array_filter($movies, fn (array $movie): bool => in_array($movie['ratingKey'], $keys, true)));

            return $found === []
                ? Http::response(null, 404)
                : Http::response(['MediaContainer' => ['size' => count($found), 'librarySectionID' => 1, 'Metadata' => $found]]);
        },
    ]);
}

/**
 * Starts a sync; the test queue runs every step at once.
 */
function syncLibraryNow(Library $library, SyncKind $kind = SyncKind::Full): SyncRun
{
    $run = app(SyncStarter::class)->start($library->fresh() ?? $library, $kind, SyncTrigger::Manual);

    expect($run)->not->toBeNull();

    return $run->fresh() ?? throw new RuntimeException('The run is gone.');
}

/**
 * Runs the run's next step as its queued job would (for tests that fake the queue).
 */
function runNextStep(SyncRun $run): void
{
    app()->call([new RunSyncStep($run->id, $run->fresh()?->cursorInt('step') ?? 0), 'handle']);
}

function indexedItem(Library $library, string $ratingKey): MediaItem
{
    return $library->items()->where('rating_key', $ratingKey)->firstOrFail();
}

/**
 * The item's stored cast and crew as [kind, name, role, thumb, position], in the order they were written.
 *
 * @return list<array{0: string, 1: string, 2: string|null, 3: string|null, 4: int}>
 */
function syncedPeople(MediaItem $item): array
{
    return array_values(MediaItemPerson::query()->where('media_item_id', $item->id)->orderBy('id')->get()
        ->map(fn (MediaItemPerson $person): array => [$person->kind, $person->name, $person->role, $person->thumb, $person->position])
        ->all());
}

/**
 * Fakes the show section (key 2) of a server: one list page per level and the full metadata of shows and episodes.
 */
function fakeSyncShows(string $baseUrl): void
{
    Http::fake([
        PlexFixtures::listUrl($baseUrl, '2', 2) => PlexFixtures::response('sync/shows'),
        PlexFixtures::listUrl($baseUrl, '2', 3) => PlexFixtures::response('sync/seasons'),
        PlexFixtures::listUrl($baseUrl, '2', 4) => PlexFixtures::response('sync/episodes'),
        "{$baseUrl}/library/metadata/*" => PlexFixtures::metadataFor('sync/shows-metadata'),
    ]);
}

/**
 * Fakes the music section (key 3) of a server: one list page per level and the full metadata of artists,
 * albums and tracks.
 *
 * @param  array<string, mixed>  $overrides  stubs that answer before the default ones (or replace them by URL)
 */
function fakeSyncMusic(string $baseUrl, array $overrides = []): void
{
    Http::fake($overrides + [
        PlexFixtures::listUrl($baseUrl, '3', 8) => PlexFixtures::response('sync/artists'),
        PlexFixtures::listUrl($baseUrl, '3', 9) => PlexFixtures::response('sync/albums'),
        PlexFixtures::listUrl($baseUrl, '3', 10) => PlexFixtures::response('sync/tracks'),
        "{$baseUrl}/library/metadata/*" => PlexFixtures::metadataFor('sync/music-metadata'),
    ]);
}

/**
 * The item's stored tags as kind => values, in the order they were written.
 *
 * @return array<string, list<string>>
 */
function syncedTags(MediaItem $item): array
{
    $tags = [];

    foreach (MediaItemTag::query()->where('media_item_id', $item->id)->orderBy('id')->get() as $tag) {
        $tags[$tag->kind][] = $tag->value;
    }

    return $tags;
}

/**
 * URLs of the recorded requests whose URL contains $part, in the order they were sent.
 *
 * @return list<string>
 */
function sentUrls(string $part): array
{
    return array_values(Http::recorded(fn (Request $request): bool => str_contains($request->url(), $part))
        ->map(fn (array $pair): string => $pair[0]->url())
        ->all());
}

describe('full sync', function () {
    beforeEach(function () {
        $this->movies = Library::factory()->for($this->server)->create(['key' => '1', 'type' => LibraryType::Movie, 'last_synced_at' => null]);
    });

    test('lists the library, reads all new movies in one details batch and records the sync', function () {
        fakeSyncMovies($this->server->base_url);

        $run = syncLibraryNow($this->movies);

        expect($run->status)->toBe(SyncStatus::Completed)
            ->and($run->kind)->toBe(SyncKind::Full)
            ->and($run->items_added)->toBe(4)
            ->and($run->items_updated)->toBe(0)
            ->and($run->items_removed)->toBe(0)
            ->and($run->phase)->toBeNull()
            ->and($run->finished_at?->toDateTimeString())->toBe('2026-12-25 12:00:00');
        $library = $this->movies->fresh();
        expect($library?->last_synced_at?->toDateTimeString())->toBe('2026-12-25 12:00:00')
            ->and($library?->last_full_synced_at?->toDateTimeString())->toBe('2026-12-25 12:00:00')
            ->and($library?->item_counts)->toBe(['movie' => 4])
            ->and($this->movies->items()->where('needs_details', true)->exists())->toBeFalse();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://plex-attic.test:32400/library/sections/1/all?type=1&includeGuids=1&sort=addedAt%3Aasc&X-Plex-Container-Start=0&X-Plex-Container-Size=500');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://plex-attic.test:32400/library/metadata/1101,1102,1103,1104?includeGuids=1');
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('X-Plex-Token', 'synthetic-sync-token')
            && ! str_contains($request->url(), 'synthetic-sync-token'));
    });

    test('lists in a stable order with overlapping pages, so an item a deletion moves up is still listed', function () {
        Queue::fake([RunSyncStep::class]);
        config(['omniscient.sync.page_size' => 20]);
        $base = $this->server->base_url;
        $movies = array_map(fn (int $number): array => syntheticMovie($number), range(1, 60));
        Http::fake(["{$base}/library/sections/1/all*" => function (Request $request) use (&$movies): null {
            if ((int) $request['X-Plex-Container-Start'] > 0 && count($movies) === 60) {
                array_splice($movies, 5, 1);
            }

            return null;
        }]);
        fakeMovieSection($base, $movies);
        $run = app(SyncStarter::class)->start($this->movies, SyncKind::Full, SyncTrigger::Manual);

        runNextStep($run);
        runNextStep($run);

        expect(sentUrls('/library/sections/'))->toBe([
            PlexFixtures::listUrl($base, '1', 1, 0, 50),
            PlexFixtures::listUrl($base, '1', 1, 40, 50),
        ]);
        expect($run->fresh()?->phase)->toBe(SyncPhase::Details)
            ->and($this->movies->items()->where('last_seen_run_id', $run->id)->count())->toBe(60)
            ->and(indexedItem($this->movies, '5051')->last_seen_run_id)->toBe($run->id);
    });

    test('reads details in up to four concurrent requests per step', function () {
        Queue::fake([RunSyncStep::class]);
        config(['omniscient.sync.details_batch_size' => 1]);
        $movies = array_map(fn (int $number): array => syntheticMovie($number), range(1, 45));
        fakeMovieSection($this->server->base_url, $movies);
        $run = app(SyncStarter::class)->start($this->movies, SyncKind::Full, SyncTrigger::Manual);
        runNextStep($run);
        expect($run->fresh())->phase->toBe(SyncPhase::Details)->progress_total->toBe(45);

        runNextStep($run);

        $requests = sentUrls('/library/metadata/');
        expect($requests)->toHaveCount(4)
            ->and(array_map(fn (string $url): int => substr_count($url, ',') + 1, $requests))->toBe([10, 10, 10, 10]);
        expect($run->fresh()?->progress_current)->toBe(40)
            ->and($this->movies->items()->where('needs_details', true)->count())->toBe(5);
    });

    test('stores item fields, external IDs, tags and merge keys of matched, unmatched and legacy agent movies', function () {
        fakeSyncMovies($this->server->base_url);

        syncLibraryNow($this->movies);

        $signal = indexedItem($this->movies, '1101');
        expect($signal)
            ->title->toBe('The Synthetic Signal')
            ->title_sort->toBe('Synthetic Signal')
            ->year->toBe(2001)
            ->content_rating->toBe('PG-13')
            ->studio->toBe('Imaginary Pictures')
            ->duration->toBe(7200000)
            ->guid->toBe('plex://movie/5f0000000000000000001101')
            ->merge_key->toBe('movie:tmdb:91101')
            ->thumb->toBe('/library/metadata/1101/thumb/1766660000')
            ->and($signal->originally_available_at?->toDateString())->toBe('2001-05-04')
            ->and($signal->plex_added_at?->toDateTimeString())->toBe('2023-11-14 22:13:20')
            ->and($signal->plex_updated_at?->toDateTimeString())->toBe('2025-12-25 10:53:20')
            ->and($signal->details_synced_at?->toDateTimeString())->toBe('2026-12-25 12:00:00')
            ->and((float) $signal->audience_rating)->toBe(8.0)
            ->and($signal->externalIds->pluck('value', 'provider')->all())->toEqual(['imdb' => 'tt0001101', 'tmdb' => '91101', 'tvdb' => '81101'])
            ->and($signal->tags->map(fn ($tag): string => "{$tag->kind}:{$tag->value}")->sort()->values()->all())
            ->toBe(['collection:Signal Collection', 'genre:Drama', 'genre:Mystery', 'genre:Thriller']);

        expect(indexedItem($this->movies, '1102'))
            ->merge_key->toBe('movie:tmdb:91102')
            ->and((float) indexedItem($this->movies, '1102')->audience_rating)->toBe(7.4);

        $unmatched = indexedItem($this->movies, '1103');
        expect($unmatched->guid)->toBe('local://1103')
            ->and($unmatched->merge_key)->toBeNull()
            ->and($unmatched->externalIds)->toBeEmpty();

        $legacy = indexedItem($this->movies, '1104');
        expect($legacy->merge_key)->toBe('movie:imdb:tt0001104')
            ->and($legacy->externalIds->pluck('value', 'provider')->all())->toBe(['imdb' => 'tt0001104']);
    });

    test('leaves out audience ratings that would round past the column', function () {
        $movies = [syntheticMovie(1, ['audienceRating' => 99.96]), syntheticMovie(2, ['audienceRating' => 99.94])];
        fakeMovieSection($this->server->base_url, $movies);

        syncLibraryNow($this->movies);

        expect(indexedItem($this->movies, '5001')->audience_rating)->toBeNull()
            ->and((float) indexedItem($this->movies, '5002')->audience_rating)->toBe(99.9);
    });

    test('stores when details were asked for, and dates a full sync from when it finished', function () {
        fakeSyncMovies($this->server->base_url, [
            '*/library/metadata/*' => function () {
                $this->travelTo(CarbonImmutable::parse('2026-12-25 12:03:00'));

                return null;
            },
        ]);

        syncLibraryNow($this->movies);

        expect(indexedItem($this->movies, '1101')->details_synced_at?->toDateTimeString())->toBe('2026-12-25 12:00:00');
        $library = $this->movies->fresh();
        expect($library?->last_synced_at?->toDateTimeString())->toBe('2026-12-25 12:00:00')
            ->and($library?->last_full_synced_at?->toDateTimeString())->toBe('2026-12-25 12:03:00');
    });

    test('stores versions, parts and streams with HDR formats, languages and external subtitles', function () {
        fakeSyncMovies($this->server->base_url);

        syncLibraryNow($this->movies);

        $signal = indexedItem($this->movies, '1101')->versions()->with(['parts', 'streams' => fn ($query) => $query->orderBy('id')])->sole();
        expect($signal)
            ->plex_media_id->toBe(11010)
            ->hdr->toBe('dolby_vision')
            ->video_resolution->toBe('4k')
            ->video_codec->toBe('hevc')
            ->audio_channels->toBe(6)
            ->bitrate->toBe(18500)
            ->and($signal->parts->sole())
            ->plex_part_id->toBe(110100)
            ->file->toBe('/media/movies/The Synthetic Signal (2001)/The Synthetic Signal (2001).mkv')
            ->size->toBe(17650000000)
            ->and($signal->streams->map(fn (MediaStream $stream): array => [
                $stream->stream_type, $stream->codec, $stream->language_code, $stream->channels, $stream->is_default, $stream->is_external,
            ])->all())->toBe([
                [1, 'hevc', null, null, true, false],
                [2, 'eac3', 'eng', 6, true, false],
                [2, 'ac3', 'dan', 2, false, false],
                [2, 'aac', 'eng', 2, false, false],
                [3, 'pgs', 'eng', null, false, false],
                [3, 'srt', 'eng', null, false, false],
                [3, 'srt', 'dan', null, false, true],
            ]);

        $harbor = indexedItem($this->movies, '1102')->versions()->with(['parts', 'streams'])->orderBy('plex_media_id')->get();
        expect($harbor)->toHaveCount(2)
            ->and($harbor[0]->hdr)->toBeNull()
            ->and($harbor[0]->parts->pluck('plex_part_id')->all())->toBe([110200])
            ->and($harbor[1]->hdr)->toBe('hdr10')
            ->and($harbor[1]->parts->pluck('plex_part_id')->sort()->values()->all())->toBe([110221, 110222])
            ->and($harbor[1]->streams->pluck('codec')->sort()->values()->all())->toBe(['hevc', 'truehd']);

        expect(indexedItem($this->movies, '1103')->versions()->sole()->hdr)->toBe('hlg');
    });

    test('stores stream titles, languages, profiles, bitrates and forced and hearing impaired flags', function () {
        fakeSyncMovies($this->server->base_url);

        syncLibraryNow($this->movies);

        $streams = MediaStream::query()->where('media_version_id', indexedItem($this->movies, '1101')->versions()->sole()->id)->orderBy('id')->get();
        expect($streams->map(fn (MediaStream $stream): array => [
            $stream->stream_type, $stream->title, $stream->language, $stream->profile, $stream->bitrate, $stream->is_forced, $stream->is_hearing_impaired,
        ])->all())->toBe([
            [1, null, null, 'main 10', 17000, false, false],
            [2, null, 'English', null, 640, false, false],
            [2, null, 'Dansk', null, 192, false, false],
            [2, "Director's Commentary", 'English', 'lc', 128, false, false],
            [3, 'Forced', 'English', null, null, true, false],
            [3, 'SDH', 'English', null, null, false, true],
            [3, null, 'Dansk', null, null, false, false],
        ])
            ->and($streams[0]->extended_display_title)->toBe('4K DoVi/HDR10 (HEVC Main 10)')
            ->and((float) $streams[0]->frame_rate)->toBe(23.976)
            ->and($streams->slice(1)->pluck('frame_rate')->filter()->all())->toBe([]);
        $harbor = indexedItem($this->movies, '1102')->versions()->where('plex_media_id', 11022)->sole()->streams;
        expect($harbor->firstWhere('stream_type', 2))->extended_display_title->toBe('English (TrueHD 7.1 Atmos)')->bitrate->toBe(4500)
            ->and((float) $harbor->firstWhere('stream_type', 1)?->frame_rate)->toBe(24.0);
    });

    test('stores the cast and crew from details in the server\'s order, never from lists', function () {
        Queue::fake([RunSyncStep::class]);
        fakeSyncMovies($this->server->base_url);
        $run = app(SyncStarter::class)->start($this->movies, SyncKind::Full, SyncTrigger::Manual);

        runNextStep($run);

        expect($run->fresh()?->phase)->toBe(SyncPhase::Details)
            ->and(MediaItemPerson::query()->exists())->toBeFalse();

        runNextStep($run);

        expect(syncedPeople(indexedItem($this->movies, '1101')))->toBe([
            ['actor', 'Ada Placeholder', 'The Courier', 'https://images.example.invalid/people/ada-placeholder.jpg', 0],
            ['actor', 'Ben Example', 'Dispatcher', null, 1],
            ['actor', 'Cora Sample', null, null, 2],
            ['director', 'Dana Fictional', null, null, 0],
            ['writer', 'Eli Madeup', null, null, 0],
            ['writer', 'Dana Fictional', null, null, 1],
        ])
            ->and(MediaItemPerson::query()->distinct()->pluck('media_item_id')->all())->toBe([indexedItem($this->movies, '1101')->id]);
    });

    test('cuts stream texts and names to their columns and drops photo URLs and frame rates that do not fit', function () {
        $long = str_repeat('x', 600);
        $movies = [syntheticMovie(1, [
            'Role' => [['tag' => $long, 'role' => $long, 'thumb' => 'https://images.example.invalid/'.$long]],
            'Media' => [['id' => 1, 'Part' => [['id' => 2, 'Stream' => [
                ['streamType' => 2, 'codec' => 'aac', 'title' => $long, 'extendedDisplayTitle' => $long, 'language' => $long, 'profile' => $long, 'bitrate' => 4294967296],
                ['streamType' => 1, 'codec' => 'h264', 'frameRate' => 'NTSC'],
                ['streamType' => 1, 'codec' => 'hevc', 'frameRate' => 1200],
            ]]]]],
        ])];
        fakeMovieSection($this->server->base_url, $movies);

        syncLibraryNow($this->movies);

        expect(MediaItemPerson::query()->sole())
            ->name->toHaveLength(255)
            ->role->toHaveLength(255)
            ->thumb->toBeNull();
        expect(MediaStream::query()->where('stream_type', 1)->pluck('frame_rate')->all())->toBe([null, null]);
        expect(MediaStream::query()->where('stream_type', 2)->sole())
            ->title->toHaveLength(255)
            ->extended_display_title->toHaveLength(255)
            ->language->toHaveLength(50)
            ->profile->toHaveLength(50)
            ->bitrate->toBeNull();
    });

    test('indexes a show library with hoisted show attributes and legacy agent GUIDs', function () {
        $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['key' => '2']);
        $base = $this->server->base_url;
        fakeSyncShows($base);

        $run = syncLibraryNow($shows);

        expect($run->status)->toBe(SyncStatus::Completed)
            ->and($run->items_added)->toBe(7)
            ->and($shows->fresh()?->item_counts)->toEqual(['show' => 2, 'season' => 2, 'episode' => 3])
            ->and($shows->items()->pluck('merge_key', 'rating_key')->all())->toEqual([
                '2101' => 'show:tmdb:62101',
                '2102' => 'show:tvdb:72102',
                '2111' => 'show:tmdb:62101:s1',
                '2112' => 'show:tvdb:72102:s1',
                '2121' => 'show:tmdb:62101:s1e1',
                '2122' => 'show:tmdb:62101:s1e2',
                '2131' => 'show:tvdb:72102:s1e1',
            ]);
        expect(indexedItem($shows, '2121'))
            ->parent_rating_key->toBe('2111')
            ->grandparent_rating_key->toBe('2101')
            ->grandparent_title->toBe('Quiet Orchard')
            ->index->toBe(1)
            ->parent_index->toBe(1);
        expect(indexedItem($shows, '2102')->externalIds->pluck('value', 'provider')->all())->toBe(['tvdb' => '72102'])
            ->and(indexedItem($shows, '2122')->externalIds)->toBeEmpty()
            ->and(indexedItem($shows, '2131')->externalIds)->toBeEmpty();
        expect(MediaStream::query()->where('stream_type', 2)->pluck('language_code')->sort()->values()->all())->toBe(['eng', 'eng', 'ger']);
        Http::assertSent(fn (Request $request): bool => $request->url() === "{$base}/library/metadata/2101,2102,2121,2122,2131?includeGuids=1");
        $orchard = indexedItem($shows, '2101');
        expect($orchard->summary)->toBe('A synthetic show about an orchard.')
            ->and($orchard->tags->map(fn ($tag): string => "{$tag->kind}:{$tag->value}")->sort()->values()->all())
            ->toBe(['collection:Orchard Collection', 'genre:Drama', 'genre:Mystery'])
            ->and($orchard->versions)->toBeEmpty()
            ->and(indexedItem($shows, '2111')->details_synced_at)->toBeNull();
    });

    test('stores the cast and crew of shows and episodes', function () {
        $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['key' => '2']);
        fakeSyncShows($this->server->base_url);

        syncLibraryNow($shows);

        expect(syncedPeople(indexedItem($shows, '2101')))->toBe([
            ['actor', 'Fay Invented', 'Orchard Keeper', 'https://images.example.invalid/people/fay-invented.jpg', 0],
            ['actor', 'Gus Pretend', 'Neighbour', null, 1],
        ])
            ->and(syncedPeople(indexedItem($shows, '2121')))->toBe([
                ['actor', 'Hal Guest', 'Visitor', null, 0],
                ['director', 'Ivy Director', null, null, 0],
                ['writer', 'Jon Writer', null, null, 0],
            ])
            ->and(syncedPeople(indexedItem($shows, '2111')))->toBe([]);
    });

    test('indexes a music library, reading the details of artists, albums and tracks', function () {
        $music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['key' => '3']);
        $base = $this->server->base_url;
        fakeSyncMusic($base);

        $run = syncLibraryNow($music);

        expect($run->status)->toBe(SyncStatus::Completed)
            ->and($music->items()->pluck('merge_key', 'rating_key')->all())->toEqual([
                '3101' => 'artist:mbid:00000000-0000-4000-8000-000000003101',
                '3111' => 'album:mbid:00000000-0000-4000-8000-000000003111',
                '3112' => null,
                '3121' => 'album:mbid:00000000-0000-4000-8000-000000003111:d1t1',
                '3122' => 'album:mbid:00000000-0000-4000-8000-000000003111:d2t1',
            ]);
        $track = indexedItem($music, '3122');
        expect($track)
            ->original_title->toBe('A Guest Singer')
            ->parent_title->toBe('Imaginary Tunes')
            ->grandparent_title->toBe('The Placeholder Band')
            ->details_synced_at->not->toBeNull()
            ->and($track->versions()->sole())->audio_codec->toBe('flac')->container->toBe('flac')
            ->and(MediaPart::query()->where('media_item_id', $track->id)->sole()->plex_part_id)->toBe(312200)
            ->and(MediaStream::query()->count())->toBe(2)
            ->and(MediaVersion::query()->count())->toBe(2);
        expect(indexedItem($music, '3111')->tags->where('kind', 'genre')->pluck('value')->sort()->values()->all())->toBe(['Dream Pop', 'Indie', 'Rock']);
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request): bool => $request->url() === "{$base}/library/metadata/3101,3111,3112,3121,3122?includeGuids=1");
    });

    test('gives the same movie on two servers the same merge key', function () {
        $cellar = MediaServer::factory()->create(['base_url' => 'http://plex-cellar.test:32400']);
        $cellarMovies = Library::factory()->for($cellar)->create(['key' => '7']);
        $copy = [...PlexFixtures::json('sync/movies')['MediaContainer']['Metadata'][0], 'ratingKey' => '9101', 'guid' => 'plex://movie/5f0000000000000000009101', 'Guid' => [['id' => 'tmdb://91101']]];
        fakeSyncMovies($this->server->base_url, [
            PlexFixtures::listUrl($cellar->base_url, '7', 1) => PlexFixtures::response('sync/movies', ['Metadata' => [$copy], 'size' => 1, 'totalSize' => 1]),
            "{$cellar->base_url}/library/metadata/9101?*" => Http::response(['MediaContainer' => ['size' => 1, 'Metadata' => [$copy]]]),
        ]);

        syncLibraryNow($this->movies);
        syncLibraryNow($cellarMovies);

        expect(indexedItem($cellarMovies, '9101')->merge_key)
            ->toBe('movie:tmdb:91101')
            ->toBe(indexedItem($this->movies, '1101')->merge_key);
    });

    test('a second full sync reads no unchanged details', function () {
        fakeSyncMovies($this->server->base_url);
        syncLibraryNow($this->movies);
        $this->travel(1)->day();

        $run = syncLibraryNow($this->movies);

        expect($run)->items_added->toBe(0)->items_updated->toBe(0)->items_removed->toBe(0);
        Http::assertSentCount(3);
    });

    test('unflags items the server returned no details for', function () {
        fakeSyncMovies($this->server->base_url, [
            "{$this->server->base_url}/library/metadata/*" => PlexFixtures::metadataFor('sync/movies-metadata', deleted: ['1104']),
        ]);

        $run = syncLibraryNow($this->movies);

        expect($run->status)->toBe(SyncStatus::Completed)
            ->and(indexedItem($this->movies, '1104'))->needs_details->toBeFalse()->details_synced_at->toBeNull()
            ->and($this->movies->items()->where('needs_details', true)->exists())->toBeFalse();
    });

    test('keeps an item the lists missed while the server still has it, and updates it', function () {
        fakeSyncMovies($this->server->base_url, [PlexFixtures::listUrl($this->server->base_url, '1', 1) => moviesWithout1104()]);
        $missed = MediaItem::factory()->for($this->movies)->create(['rating_key' => '1104', 'title' => 'Stale Title', 'details_synced_at' => now()]);

        $run = syncLibraryNow($this->movies);

        expect($run)->status->toBe(SyncStatus::Completed)->items_removed->toBe(0);
        expect($missed->fresh())
            ->title->toBe('Legacy Lighthouse')
            ->last_seen_run_id->toBe($run->id)
            ->merge_key->toBe('movie:imdb:tt0001104');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://plex-attic.test:32400/library/metadata/1104?includeGuids=1');
    });

    test('removes an item the server no longer has, with its versions and IDs', function () {
        fakeSyncMovies($this->server->base_url, [
            PlexFixtures::listUrl($this->server->base_url, '1', 1) => moviesWithout1104(),
            "{$this->server->base_url}/library/metadata/*" => PlexFixtures::metadataFor('sync/movies-metadata', deleted: ['1104']),
        ]);
        $gone = MediaItem::factory()->for($this->movies)->create(['rating_key' => '1104', 'details_synced_at' => now()]);
        MediaVersion::query()->create(['media_item_id' => $gone->id, 'plex_media_id' => 11040]);
        MediaItemExternalId::query()->create(['media_item_id' => $gone->id, 'provider' => 'imdb', 'value' => 'tt0001104']);

        $run = syncLibraryNow($this->movies);

        expect($run)->status->toBe(SyncStatus::Completed)->items_removed->toBe(1);
        $this->assertModelMissing($gone);
        expect(MediaVersion::query()->where('media_item_id', $gone->id)->exists())->toBeFalse()
            ->and(MediaItemExternalId::query()->where('media_item_id', $gone->id)->exists())->toBeFalse()
            ->and($this->movies->items()->count())->toBe(3)
            ->and($this->movies->fresh()?->item_counts)->toBe(['movie' => 3]);
    });

    test('checks unlisted items one by one when the server answers for none of them, removing only those it does not know', function () {
        $base = $this->server->base_url;
        fakeSyncMovies($base, [
            PlexFixtures::listUrl($base, '1', 1) => moviesWithout1104(),
            "{$base}/library/metadata/1104,1105?*" => Http::response(['MediaContainer' => ['size' => 0, 'librarySectionID' => 1]]),
            "{$base}/library/metadata/1105?*" => Http::response(null, 404),
        ]);
        $missed = MediaItem::factory()->for($this->movies)->create(['rating_key' => '1104']);
        $gone = MediaItem::factory()->for($this->movies)->create(['rating_key' => '1105']);

        $run = syncLibraryNow($this->movies);

        expect($run)->status->toBe(SyncStatus::Completed)->items_removed->toBe(1);
        expect($missed->fresh()?->title)->toBe('Legacy Lighthouse');
        $this->assertModelMissing($gone);
        expect(sentUrls('/library/metadata/110'))->toContain("{$base}/library/metadata/1104?includeGuids=1", "{$base}/library/metadata/1105?includeGuids=1");
    });

    test('removes nothing when the server cannot be asked about an unlisted item', function () {
        fakeSyncMovies($this->server->base_url, [
            PlexFixtures::listUrl($this->server->base_url, '1', 1) => moviesWithout1104(),
            "{$this->server->base_url}/library/metadata/1104?*" => Http::response([], 500),
        ]);
        $unlisted = MediaItem::factory()->for($this->movies)->create(['rating_key' => '1104', 'details_synced_at' => now()]);

        expect(fn () => syncLibraryNow($this->movies))->toThrow(MediaServerException::class);

        $this->assertModelExists($unlisted);
        expect($this->movies->syncRuns()->sole()->status)->toBe(SyncStatus::Failed);
    });
});

describe('incremental sync', function () {
    beforeEach(function () {
        $this->movies = Library::factory()->for($this->server)->create(['key' => '1']);
        $this->changesUrl = PlexFixtures::listUrl($this->server->base_url, '1', 1, filter: '&updatedAt%3E%3E=1798199700');
    });

    test('asks only for items changed since five minutes before the last sync and never removes items', function () {
        $changes = ['title' => 'The Synthetic Signal (Extended)', 'updatedAt' => 1798200400];
        $listed = [...PlexFixtures::json('sync/movies')['MediaContainer']['Metadata'][0], ...$changes];
        $details = [...PlexFixtures::json('sync/movies-metadata')['MediaContainer']['Metadata'][0], ...$changes];
        fakeSyncMovies($this->server->base_url, [
            $this->changesUrl => PlexFixtures::response('sync/movies', ['Metadata' => [$listed], 'size' => 1, 'totalSize' => 1]),
            'http://plex-attic.test:32400/library/metadata/1101?*' => Http::response(['MediaContainer' => ['size' => 1, 'librarySectionID' => 1, 'Metadata' => [$details]]]),
        ]);
        syncLibraryNow($this->movies);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        $run = syncLibraryNow($this->movies, SyncKind::Incremental);

        expect($run)
            ->kind->toBe(SyncKind::Incremental)
            ->status->toBe(SyncStatus::Completed)
            ->items_added->toBe(0)
            ->items_updated->toBe(1)
            ->items_removed->toBe(0);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://plex-attic.test:32400/library/sections/1/all?type=1&includeGuids=1&sort=addedAt%3Aasc&updatedAt%3E%3E=1798199700&X-Plex-Container-Start=0&X-Plex-Container-Size=500');
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://plex-attic.test:32400/library/metadata/1101?includeGuids=1');
        expect(indexedItem($this->movies, '1101'))
            ->title->toBe('The Synthetic Signal (Extended)')
            ->needs_details->toBeFalse()
            ->and($this->movies->items()->count())->toBe(4);
        $library = $this->movies->fresh();
        expect($library?->last_synced_at?->toDateTimeString())->toBe('2026-12-25 12:20:00')
            ->and($library?->last_full_synced_at?->toDateTimeString())->toBe('2026-12-25 12:00:00');
    });

    test('replaces the cast and crew and stream details of a changed movie', function () {
        $listed = [...PlexFixtures::json('sync/movies')['MediaContainer']['Metadata'][0], 'updatedAt' => 1798200400];
        $details = [...PlexFixtures::json('sync/movies-metadata')['MediaContainer']['Metadata'][0], 'updatedAt' => 1798200400];
        $details['Role'] = [['tag' => 'Ada Placeholder', 'role' => 'The Courier'], ['tag' => 'Kim Newcast', 'role' => 'Stranger']];
        unset($details['Director'], $details['Writer']);
        $details['Media'][0]['Part'][0]['Stream'][4] = [...$details['Media'][0]['Part'][0]['Stream'][4], 'forced' => false, 'title' => 'Signs and songs'];
        fakeSyncMovies($this->server->base_url, [
            $this->changesUrl => PlexFixtures::response('sync/movies', ['Metadata' => [$listed], 'size' => 1, 'totalSize' => 1]),
            'http://plex-attic.test:32400/library/metadata/1101?*' => Http::response(['MediaContainer' => ['size' => 1, 'librarySectionID' => 1, 'Metadata' => [$details]]]),
        ]);
        syncLibraryNow($this->movies);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        syncLibraryNow($this->movies, SyncKind::Incremental);

        $signal = indexedItem($this->movies, '1101');
        expect(syncedPeople($signal))->toBe([
            ['actor', 'Ada Placeholder', 'The Courier', null, 0],
            ['actor', 'Kim Newcast', 'Stranger', null, 1],
        ]);
        expect($signal->versions()->sole()->streams()->where('codec', 'pgs')->sole())
            ->title->toBe('Signs and songs')
            ->is_forced->toBeFalse();
    });

    test('reads details again for a movie whose files changed', function () {
        $harbor = PlexFixtures::json('sync/movies')['MediaContainer']['Metadata'][1];
        $harbor['Media'][0]['Part'][0]['id'] = 110299;
        fakeSyncMovies($this->server->base_url, [
            $this->changesUrl => PlexFixtures::response('sync/movies', ['Metadata' => [$harbor], 'size' => 1, 'totalSize' => 1]),
        ]);
        syncLibraryNow($this->movies);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        $run = syncLibraryNow($this->movies, SyncKind::Incremental);

        expect($run->items_updated)->toBe(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://plex-attic.test:32400/library/metadata/1102?includeGuids=1');
    });

    test('rebuilds the merge keys of seasons and episodes when their show is matched again', function () {
        $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['key' => '2']);
        $base = $this->server->base_url;
        $since = '&updatedAt%3E%3E=1798199700';
        $rematched = ['Guid' => [['id' => 'imdb://tt0002101'], ['id' => 'tmdb://62199']], 'updatedAt' => 1798200400];
        $nothingChanged = fn (): PromiseInterface => Http::response(['MediaContainer' => ['size' => 0, 'totalSize' => 0, 'librarySectionID' => 2]]);
        Http::fake([
            PlexFixtures::listUrl($base, '2', 2, filter: $since) => PlexFixtures::response('sync/shows', [
                'Metadata' => [[...PlexFixtures::json('sync/shows')['MediaContainer']['Metadata'][0], ...$rematched]],
                'size' => 1,
                'totalSize' => 1,
            ]),
            PlexFixtures::listUrl($base, '2', 3, filter: $since) => $nothingChanged(),
            PlexFixtures::listUrl($base, '2', 4, filter: $since) => $nothingChanged(),
            "{$base}/library/metadata/2101?*" => Http::response(['MediaContainer' => [
                'size' => 1,
                'librarySectionID' => 2,
                'Metadata' => [[...PlexFixtures::json('sync/shows-metadata')['MediaContainer']['Metadata'][0], ...$rematched]],
            ]]),
            PlexFixtures::listUrl($base, '2', 2) => PlexFixtures::response('sync/shows'),
            PlexFixtures::listUrl($base, '2', 3) => PlexFixtures::response('sync/seasons'),
            PlexFixtures::listUrl($base, '2', 4) => PlexFixtures::response('sync/episodes'),
            "{$base}/library/metadata/*" => PlexFixtures::metadataFor('sync/shows-metadata'),
        ]);
        syncLibraryNow($shows);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        syncLibraryNow($shows, SyncKind::Incremental);

        expect($shows->items()->pluck('merge_key', 'rating_key')->all())->toEqual([
            '2101' => 'show:tmdb:62199',
            '2102' => 'show:tvdb:72102',
            '2111' => 'show:tmdb:62199:s1',
            '2112' => 'show:tvdb:72102:s1',
            '2121' => 'show:tmdb:62199:s1e1',
            '2122' => 'show:tmdb:62199:s1e2',
            '2131' => 'show:tvdb:72102:s1e1',
        ]);
    });
});

describe('music details', function () {
    beforeEach(function () {
        $this->music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['key' => '3']);
        $this->changesUrl = fn (int $type): string => PlexFixtures::listUrl($this->server->base_url, '3', $type, filter: '&updatedAt%3E%3E=1798199700');
        $this->nothingChanged = fn (): PromiseInterface => Http::response(['MediaContainer' => ['size' => 0, 'totalSize' => 0, 'librarySectionID' => 3]]);
    });

    test('stores the release types, styles, moods, countries and Last.fm listeners of artists, albums and tracks', function () {
        fakeSyncMusic($this->server->base_url);

        syncLibraryNow($this->music);

        expect(syncedTags(indexedItem($this->music, '3101')))->toBe([
            'genre' => ['Rock', 'Pop'],
            'style' => ['Indie Rock', 'Shoegaze'],
            'mood' => ['Brooding'],
            'country' => ['Sweden'],
        ])
            ->and(syncedTags(indexedItem($this->music, '3111')))->toBe([
                'genre' => ['Rock', 'Indie', 'Dream Pop'],
                'style' => ['Shoegaze', 'Dream Pop'],
                'mood' => ['Wistful', 'Atmospheric'],
                'format' => ['EP'],
                'subformat' => ['Live'],
            ])
            ->and(syncedTags(indexedItem($this->music, '3121')))->toBe(['genre' => ['Rock'], 'mood' => ['Warm']])
            ->and(indexedItem($this->music, '3121')->rating_count)->toBe(12480)
            ->and(indexedItem($this->music, '3122')->rating_count)->toBeNull();
    });

    test('stores the sample rate, bit depth, channel layout, loudness, gains and peaks of audio streams', function () {
        fakeSyncMusic($this->server->base_url);

        syncLibraryNow($this->music);

        expect(indexedItem($this->music, '3121')->versions()->sole()->streams()->sole())
            ->stream_type->toBe(2)
            ->codec->toBe('flac')
            ->bitrate->toBe(2904)
            ->sampling_rate->toBe(96000)
            ->bit_depth->toBe(24)
            ->audio_channel_layout->toBe('stereo')
            ->loudness->toBe(-9.21)
            ->loudness_range->toBe(6.1)
            ->gain->toBe(-4.79)
            ->album_gain->toBe(-5.1)
            ->peak->toBe(0.988007)
            ->album_peak->toBe(1.012);
        expect(indexedItem($this->music, '3122')->versions()->sole()->streams()->sole())
            ->sampling_rate->toBe(44100)
            ->bit_depth->toBe(16)
            ->loudness->toBeNull()
            ->gain->toBeNull()
            ->peak->toBeNull();
    });

    test('drops audio details that do not fit their columns', function () {
        $long = str_repeat('x', 31);
        $tracks = PlexFixtures::json('sync/music-metadata');
        $tracks['MediaContainer']['Metadata'][3]['Media'][0]['Part'][0]['Stream'][0] = [
            'streamType' => 2, 'codec' => 'flac', 'samplingRate' => -44100, 'bitDepth' => 256, 'audioChannelLayout' => $long,
            'loudness' => -1000, 'lra' => 999.996, 'gain' => 'NaN', 'albumGain' => -999.99, 'peak' => -0.5, 'albumPeak' => 100,
        ];
        fakeSyncMusic($this->server->base_url, ["{$this->server->base_url}/library/metadata/*" => Http::response($tracks)]);

        syncLibraryNow($this->music);

        expect(indexedItem($this->music, '3121')->versions()->sole()->streams()->sole())
            ->sampling_rate->toBeNull()
            ->bit_depth->toBeNull()
            ->audio_channel_layout->toBeNull()
            ->loudness->toBeNull()
            ->loudness_range->toBeNull()
            ->gain->toBeNull()
            ->album_gain->toBe(-999.99)
            ->peak->toBeNull()
            ->album_peak->toBeNull();
    });

    test('takes the files of tracks from their details, never from the list', function () {
        fakeSyncMusic($this->server->base_url, [
            "{$this->server->base_url}/library/metadata/*" => PlexFixtures::metadataFor('sync/music-metadata', deleted: ['3121']),
        ]);

        syncLibraryNow($this->music);

        expect(indexedItem($this->music, '3121')->versions()->exists())->toBeFalse()
            ->and(indexedItem($this->music, '3122')->versions()->sole()->plex_media_id)->toBe(31220);
    });

    test('keeps what only details carry when a list updates an item whose details then cannot be read', function () {
        $base = $this->server->base_url;
        $changedAlbum = [...PlexFixtures::json('sync/albums')['MediaContainer']['Metadata'][0], 'updatedAt' => 1798200400, 'Genre' => [['tag' => 'Post-Rock']]];
        // Listed again inside the change margin, unchanged; lists carry no rating count.
        $unchangedTrack = PlexFixtures::json('sync/tracks')['MediaContainer']['Metadata'][0];
        fakeSyncMusic($base, [
            ($this->changesUrl)(8) => ($this->nothingChanged)(),
            ($this->changesUrl)(9) => PlexFixtures::response('sync/albums', ['Metadata' => [$changedAlbum], 'size' => 1, 'totalSize' => 1]),
            ($this->changesUrl)(10) => PlexFixtures::response('sync/tracks', ['Metadata' => [$unchangedTrack], 'size' => 1, 'totalSize' => 1]),
            "{$base}/library/metadata/3111?*" => Http::response(null, 404),
        ]);
        syncLibraryNow($this->music);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        $run = syncLibraryNow($this->music, SyncKind::Incremental);

        expect($run)->status->toBe(SyncStatus::Completed)->items_updated->toBe(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === "{$base}/library/metadata/3111?includeGuids=1");
        expect(syncedTags(indexedItem($this->music, '3111')))->toBe([
            'style' => ['Shoegaze', 'Dream Pop'],
            'mood' => ['Wistful', 'Atmospheric'],
            'format' => ['EP'],
            'subformat' => ['Live'],
            'genre' => ['Post-Rock'],
        ])
            ->and(indexedItem($this->music, '3121')->rating_count)->toBe(12480);
    });

    test('replaces the tags, listeners and audio details of a changed track', function () {
        $base = $this->server->base_url;
        $listed = [...PlexFixtures::json('sync/tracks')['MediaContainer']['Metadata'][0], 'updatedAt' => 1798200400];
        $details = [...PlexFixtures::json('sync/music-metadata')['MediaContainer']['Metadata'][3], 'updatedAt' => 1798200400, 'ratingCount' => 13001, 'Mood' => [['tag' => 'Calm']]];
        unset($details['Genre']);
        $details['Media'][0]['Part'][0]['Stream'][0] = ['streamType' => 2, 'codec' => 'flac', 'samplingRate' => 48000, 'bitDepth' => 24, 'loudness' => -8];
        fakeSyncMusic($base, [
            ($this->changesUrl)(8) => ($this->nothingChanged)(),
            ($this->changesUrl)(9) => ($this->nothingChanged)(),
            ($this->changesUrl)(10) => PlexFixtures::response('sync/tracks', ['Metadata' => [$listed], 'size' => 1, 'totalSize' => 1]),
            "{$base}/library/metadata/3121?*" => Http::response(['MediaContainer' => ['size' => 1, 'librarySectionID' => 3, 'Metadata' => [$details]]]),
        ]);
        syncLibraryNow($this->music);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        syncLibraryNow($this->music, SyncKind::Incremental);

        $track = indexedItem($this->music, '3121');
        expect(syncedTags($track))->toBe(['mood' => ['Calm']])
            ->and($track->rating_count)->toBe(13001);
        expect($track->versions()->sole()->streams()->sole())
            ->sampling_rate->toBe(48000)
            ->loudness->toBe(-8.0)
            ->gain->toBeNull()
            ->audio_channel_layout->toBeNull();
    });

    test('reads details again for a track whose files changed', function () {
        $base = $this->server->base_url;
        $upgraded = PlexFixtures::json('sync/tracks')['MediaContainer']['Metadata'][1];
        $upgraded['Media'][0]['Part'][0]['id'] = 312299;
        fakeSyncMusic($base, [
            ($this->changesUrl)(8) => ($this->nothingChanged)(),
            ($this->changesUrl)(9) => ($this->nothingChanged)(),
            ($this->changesUrl)(10) => PlexFixtures::response('sync/tracks', ['Metadata' => [$upgraded], 'size' => 1, 'totalSize' => 1]),
        ]);
        syncLibraryNow($this->music);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        $run = syncLibraryNow($this->music, SyncKind::Incremental);

        expect($run->items_updated)->toBe(1);
        Http::assertSent(fn (Request $request): bool => $request->url() === "{$base}/library/metadata/3122?includeGuids=1");
    });
});

describe('total sizes', function () {
    test('adds up the files of each movie, episode and track, and of the episodes and tracks of each season, show, album and artist', function () {
        $movies = Library::factory()->for($this->server)->create(['key' => '1']);
        $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['key' => '2']);
        $music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['key' => '3']);
        $base = $this->server->base_url;
        Http::fake([
            PlexFixtures::listUrl($base, '1', 1) => PlexFixtures::response('sync/movies'),
            PlexFixtures::listUrl($base, '2', 2) => PlexFixtures::response('sync/shows'),
            PlexFixtures::listUrl($base, '2', 3) => PlexFixtures::response('sync/seasons'),
            PlexFixtures::listUrl($base, '2', 4) => PlexFixtures::response('sync/episodes'),
            PlexFixtures::listUrl($base, '3', 8) => PlexFixtures::response('sync/artists'),
            PlexFixtures::listUrl($base, '3', 9) => PlexFixtures::response('sync/albums'),
            PlexFixtures::listUrl($base, '3', 10) => PlexFixtures::response('sync/tracks'),
            "{$base}/library/metadata/11*" => PlexFixtures::metadataFor('sync/movies-metadata'),
            "{$base}/library/metadata/21*" => PlexFixtures::metadataFor('sync/shows-metadata'),
            "{$base}/library/metadata/31*" => PlexFixtures::metadataFor('sync/music-metadata'),
        ]);

        foreach ([$movies, $shows, $music] as $library) {
            expect(syncLibraryNow($library)->status)->toBe(SyncStatus::Completed);
        }

        expect($movies->items()->pluck('total_size', 'rating_key')->all())->toEqual([
            '1101' => 17650000000,
            '1102' => 67650000000,
            '1103' => 900000000,
            '1104' => 1400000000,
        ])
            ->and($shows->items()->pluck('total_size', 'rating_key')->all())->toEqual([
                '2101' => 3000000000,
                '2102' => 1500000000,
                '2111' => 3000000000,
                '2112' => 1500000000,
                '2121' => 1500000000,
                '2122' => 1500000000,
                '2131' => 1500000000,
            ])
            ->and($music->items()->pluck('total_size', 'rating_key')->all())->toEqual([
                '3101' => 44000000,
                '3111' => 44000000,
                '3112' => null,
                '3121' => 22000000,
                '3122' => 22000000,
            ]);
    });

    test('follows a changed episode file into its season and show on an incremental sync', function () {
        $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['key' => '2']);
        $base = $this->server->base_url;
        $since = '&updatedAt%3E%3E=1798199700';
        $upgraded = function (array $episode): array {
            $episode['updatedAt'] = 1798200400;
            $episode['Media'][0]['Part'][0] = [...$episode['Media'][0]['Part'][0], 'id' => 212299, 'size' => 4000000000];

            return $episode;
        };
        $nothingChanged = fn (): PromiseInterface => Http::response(['MediaContainer' => ['size' => 0, 'totalSize' => 0, 'librarySectionID' => 2]]);
        Http::fake([
            PlexFixtures::listUrl($base, '2', 2, filter: $since) => $nothingChanged(),
            PlexFixtures::listUrl($base, '2', 3, filter: $since) => $nothingChanged(),
            PlexFixtures::listUrl($base, '2', 4, filter: $since) => PlexFixtures::response('sync/episodes', [
                'Metadata' => [$upgraded(PlexFixtures::json('sync/episodes')['MediaContainer']['Metadata'][1])],
                'size' => 1,
                'totalSize' => 1,
            ]),
            "{$base}/library/metadata/2122?*" => Http::response(['MediaContainer' => [
                'size' => 1,
                'librarySectionID' => 2,
                'Metadata' => [$upgraded(PlexFixtures::json('sync/shows-metadata')['MediaContainer']['Metadata'][3])],
            ]]),
        ]);
        fakeSyncShows($base);
        syncLibraryNow($shows);
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:20:00'));

        $run = syncLibraryNow($shows, SyncKind::Incremental);

        expect($run)->status->toBe(SyncStatus::Completed)->items_updated->toBe(1)
            ->and($shows->items()->pluck('total_size', 'rating_key')->all())->toEqual([
                '2101' => 5500000000,
                '2102' => 1500000000,
                '2111' => 5500000000,
                '2112' => 1500000000,
                '2121' => 1500000000,
                '2122' => 4000000000,
                '2131' => 1500000000,
            ]);
    });

    test('adds up the sizes in chunks of items, resuming after the last saved one', function () {
        Queue::fake([RunSyncStep::class]);
        $this->app->instance(TotalSizes::class, new TotalSizes(chunkSize: 1));
        $movies = Library::factory()->for($this->server)->create(['key' => '1']);
        fakeSyncMovies($this->server->base_url);
        $run = app(SyncStarter::class)->start($movies, SyncKind::Full, SyncTrigger::Manual);
        for ($steps = 0; $steps < 10 && $run->fresh()?->phase !== SyncPhase::Finish; $steps++) {
            runNextStep($run);
        }
        $finishing = $run->fresh();
        expect($finishing)->phase->toBe(SyncPhase::Finish)->progress_current->toBe(0)->progress_total->toBe(4)
            ->and($finishing?->cursor)->toMatchArray(['after_key' => '']);

        $finishing?->forceFill(['cursor' => [...$finishing->cursor ?? [], 'after_key' => '1102']])->save();
        runNextStep($run);

        expect($run->fresh())->status->toBe(SyncStatus::Completed)->progress_current->toBe(2)
            ->and($movies->items()->pluck('total_size', 'rating_key')->all())->toEqual([
                '1101' => null,
                '1102' => null,
                '1103' => 900000000,
                '1104' => 1400000000,
            ]);
    });
});

describe('steps', function () {
    beforeEach(function () {
        $this->movies = Library::factory()->for($this->server)->create(['key' => '1', 'last_synced_at' => null]);
    });

    test('marks the run failed with a readable reason and keeps the last sync time', function (Closure $answer, string $reason) {
        $this->movies->forceFill(['last_synced_at' => '2026-12-25 11:00:00'])->save();
        Http::fake(['http://plex-attic.test:32400/library/sections/1/all*' => $answer()]);

        expect(fn () => app(SyncStarter::class)->start($this->movies, SyncKind::Incremental, SyncTrigger::Manual))
            ->toThrow(MediaServerException::class);

        expect($this->movies->syncRuns()->sole())
            ->status->toBe(SyncStatus::Failed)
            ->error->toBe("Could not read from Attic Server while listing movies: {$reason}")
            ->finished_at->not->toBeNull();
        expect($this->movies->fresh()?->last_synced_at?->toDateTimeString())->toBe('2026-12-25 11:00:00');
    })->with([
        'server error' => [fn () => Http::response([], 500), 'Unexpected response (HTTP 500).'],
        'not JSON' => [
            fn () => Http::response('<html></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
            "The server's answer could not be read (HTTP 200, text/html, 13 bytes): Syntax error.",
        ],
        'empty' => [fn () => Http::response('', 200), 'The server sent an empty answer (HTTP 200, no content type, 0 bytes).'],
        'no container' => [
            fn () => Http::response(['errors' => []], 200),
            "The server's answer had no MediaContainer (HTTP 200, application/json, 13 bytes).",
        ],
    ]);

    test('reads answers whose text holds invalid UTF-8 or raw control characters from file tags', function () {
        $body = (string) json_encode(['MediaContainer' => ['size' => 1, 'totalSize' => 1, 'Metadata' => [syntheticMovie(1, ['title' => 'TITLE'])]]]);
        $body = str_replace('TITLE', "Tagged\x00Title \xC3(Remaster)", $body);
        Http::fake([
            'http://plex-attic.test:32400/library/sections/1/all*' => Http::response($body, 200, ['Content-Type' => 'application/json']),
            'http://plex-attic.test:32400/library/metadata/*' => Http::response($body, 200, ['Content-Type' => 'application/json']),
        ]);

        expect(syncLibraryNow($this->movies))->status->toBe(SyncStatus::Completed)->items_added->toBe(1);
        expect(indexedItem($this->movies, '5001'))->title->toBe("Tagged Title \u{FFFD}(Remaster)");
    });

    test('retries a failed step from the saved cursor', function () {
        Queue::fake([RunSyncStep::class]);
        $list = PlexFixtures::listUrl($this->server->base_url, '1', 1);
        fakeSyncMovies($this->server->base_url, [
            $list => Http::sequence()->push([], 500)->pushResponse(PlexFixtures::response('sync/movies')),
        ]);
        $run = app(SyncStarter::class)->start($this->movies, SyncKind::Full, SyncTrigger::Manual);

        expect(fn () => runNextStep($run))->toThrow(MediaServerException::class);
        expect($run->fresh())->status->toBe(SyncStatus::Running)->cursor->toBe(['type' => 'movie', 'offset' => 0, 'step' => 0]);
        for ($steps = 0; $steps < 10 && $run->fresh()?->status->isActive(); $steps++) {
            runNextStep($run);
        }

        expect($run->fresh())->status->toBe(SyncStatus::Completed)->items_added->toBe(4);
        expect(sentUrls('/library/sections/'))->toBe([$list, $list]);
    });

    test('runs each step once, however often its job is delivered', function () {
        Queue::fake([RunSyncStep::class]);
        fakeSyncMovies($this->server->base_url);
        $run = app(SyncStarter::class)->start($this->movies, SyncKind::Full, SyncTrigger::Manual);
        $job = new RunSyncStep($run->id, 0);

        app()->call([$job, 'handle']);
        app()->call([$job, 'handle']);

        expect($run->fresh())->phase->toBe(SyncPhase::Details)->cursor->toBe(['after' => 0, 'step' => 1]);
        Http::assertSentCount(1);
        Queue::assertPushed(RunSyncStep::class, 2);
        Queue::assertPushed(RunSyncStep::class, fn (RunSyncStep $next): bool => $next->syncRunId === $run->id && $next->step === 1);
    });

    test('leaves a run to the job already running one of its steps', function () {
        Queue::fake([RunSyncStep::class]);
        Sleep::fake(syncWithCarbon: true);
        fakeSyncMovies($this->server->base_url);
        $run = app(SyncStarter::class)->start($this->movies, SyncKind::Full, SyncTrigger::Manual);
        $lock = Cache::lock("omniscient:sync:run:{$run->id}", 80);
        $lock->get();

        runNextStep($run);

        Http::assertNothingSent();
        expect($run->fresh()?->status)->toBe(SyncStatus::Queued);
        Queue::assertPushed(RunSyncStep::class, 1);
        $lock->release();
    });

    test('writes nothing when sync is turned off while a step waits for the server', function () {
        fakeSyncMovies($this->server->base_url, [
            '*/library/sections/1/all*' => function () {
                $this->movies->forceFill(['sync_enabled' => false])->save();

                return null;
            },
        ]);

        $run = syncLibraryNow($this->movies);

        expect($run)
            ->status->toBe(SyncStatus::Failed)
            ->error->toBe('Sync was turned off for this library.');
        expect($this->movies->items()->exists())->toBeFalse()
            ->and($this->movies->fresh())->last_synced_at->toBeNull()->item_counts->toBeNull();
    });

    test('does not complete a run that was failed while its step waited for the server', function () {
        fakeSyncMovies($this->server->base_url, [
            '*/library/metadata/*' => function () {
                SyncRun::query()->update(['status' => SyncStatus::Failed, 'error' => 'The sync stopped responding.']);

                return null;
            },
        ]);

        $run = syncLibraryNow($this->movies);

        expect($run)
            ->status->toBe(SyncStatus::Failed)
            ->error->toBe('The sync stopped responding.');
        expect($this->movies->items()->whereNotNull('details_synced_at')->exists())->toBeFalse()
            ->and($this->movies->fresh())->last_synced_at->toBeNull()->item_counts->toBeNull();
    });

    test('keeps the page and details batch sizes within bounds', function (int $setting, int $pageSize, int $batchSize) {
        config(['omniscient.sync.page_size' => $setting, 'omniscient.sync.details_batch_size' => $setting]);

        expect(LibrarySync::pageSize())->toBe($pageSize)
            ->and(LibrarySync::detailsBatchSize())->toBe($batchSize);
    })->with([
        'too small' => [1, 50, 10],
        'within both' => [80, 80, 80],
        'too large' => [5000, 1000, 100],
    ]);
});
