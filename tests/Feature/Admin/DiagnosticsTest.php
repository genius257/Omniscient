<?php

use App\Enums\LibraryType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\plex\PlexFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->admin = User::factory()->admin()->create();
    $this->server = MediaServer::factory()->create([
        'identifier' => PlexFixtures::MACHINE_IDENTIFIER,
        'name' => 'Attic Server',
        'base_url' => 'http://plex-attic.test:32400',
        'access_token' => PlexFixtures::ACCOUNT_TOKEN,
    ]);
    $this->movies = Library::factory()->for($this->server)->create(['key' => '1', 'title' => 'Test Movies']);
    $this->shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['key' => '2', 'title' => 'Test Shows']);
    $this->music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['key' => '3', 'title' => 'Test Music']);
});

/**
 * The Attic Server's responses for every request an export of all three libraries makes.
 */
function fakeAtticServer(): void
{
    $base = 'http://plex-attic.test:32400';
    $secondMovie = PlexFixtures::json('movies-all');
    $secondMovie['MediaContainer']['Metadata'] = [$secondMovie['MediaContainer']['Metadata'][1]];

    Http::fake([
        "{$base}/library/sections" => PlexFixtures::response('sections'),
        "{$base}/library/sections/1/all*" => PlexFixtures::response('movies-all'),
        "{$base}/library/sections/2/all*" => PlexFixtures::response('shows-all'),
        "{$base}/library/sections/3/all*" => PlexFixtures::response('music-all'),
        "{$base}/library/metadata/101" => PlexFixtures::response('movie-101'),
        "{$base}/library/metadata/102" => Http::response($secondMovie),
        "{$base}/library/metadata/201" => PlexFixtures::response('show-201'),
        "{$base}/library/metadata/201/children*" => PlexFixtures::response('show-201-children'),
        "{$base}/library/metadata/211/children*" => PlexFixtures::response('season-211-children'),
        "{$base}/library/metadata/212/children*" => PlexFixtures::response('season-212-children'),
        "{$base}/library/metadata/301" => PlexFixtures::response('artist-301'),
        "{$base}/library/metadata/301/children*" => PlexFixtures::response('artist-301-children'),
        "{$base}/library/metadata/311/children*" => PlexFixtures::response('album-311-children'),
    ]);
}

/**
 * @param  array<int, bool>  $anonymize  library id => anonymize
 */
function exportLibraries(array $anonymize, array $items = []): TestResponse
{
    return test()->actingAs(test()->admin)->postJson(route('admin.diagnostics.export'), [
        'server' => test()->server->id,
        'libraries' => array_map(fn (int $id, bool $anonymize): array => [
            'id' => $id, 'included' => true, 'item_limit' => 10, 'anonymize' => $anonymize,
        ], array_keys($anonymize), $anonymize),
        'items' => $items,
    ]);
}

/**
 * @return array<string, mixed>
 */
function exportedBody(TestResponse $response, string $path): array
{
    return collect($response->json('responses'))->firstWhere('path', $path)['body'];
}

test('the page lists servers and libraries with anonymize on by default for video', function () {
    $response = $this->actingAs($this->admin)->get(route('admin.diagnostics.index'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('admin/diagnostics')
        ->where('servers.0.id', $this->server->id)
        ->where('servers.0.name', 'Attic Server')
        ->where('servers.0.libraries', [
            ['id' => $this->movies->id, 'title' => 'Test Movies', 'type' => 'movie', 'typeLabel' => 'Movies', 'anonymizeByDefault' => true],
            ['id' => $this->music->id, 'title' => 'Test Music', 'type' => 'music', 'typeLabel' => 'Music', 'anonymizeByDefault' => false],
            ['id' => $this->shows->id, 'title' => 'Test Shows', 'type' => 'show', 'typeLabel' => 'TV shows', 'anonymizeByDefault' => true],
        ])
        ->where('itemLimit', ['default' => 10, 'max' => 50]),
    );
});

test('children are requested with their external IDs', function () {
    fakeAtticServer();

    exportLibraries([$this->shows->id => true, $this->music->id => false])->assertOk();

    $childRequests = Http::recorded(fn (Request $request) => str_contains($request->url(), '/children'));

    expect($childRequests)->not->toBeEmpty();
    $childRequests->each(fn (array $pair) => expect($pair[0]->url())->toContain('includeGuids=1'));
});

describe('search', function () {
    test('returns only items from the linked libraries', function () {
        Http::fake(['http://plex-attic.test:32400/hubs/search*' => PlexFixtures::response('search')]);

        $response = $this->actingAs($this->admin)->getJson(route('admin.diagnostics.search', ['server' => $this->server->id, 'query' => 'Synthetic']));

        $response->assertOk()->assertExactJson(['items' => [
            ['ratingKey' => '101', 'title' => 'The Synthetic Signal', 'type' => 'movie', 'year' => 2001, 'libraryId' => $this->movies->id],
            ['ratingKey' => '221', 'title' => 'Quiet Orchard · Pilot Light', 'type' => 'episode', 'year' => 2019, 'libraryId' => $this->shows->id],
        ]]);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://plex-attic.test:32400/hubs/search?')
            && $request['query'] === 'Synthetic'
            && $request->hasHeader('X-Plex-Token', PlexFixtures::ACCOUNT_TOKEN));
    });

    test('needs at least two characters', function () {
        $response = $this->actingAs($this->admin)->getJson(route('admin.diagnostics.search', ['server' => $this->server->id, 'query' => 'a']));

        $response->assertUnprocessable()->assertJsonValidationErrors('query');
    });
});

describe('export', function () {
    test('never contains tokens, addresses, server identity, account data or watch state', function () {
        fakeAtticServer();

        $response = exportLibraries([$this->movies->id => false, $this->shows->id => false, $this->music->id => false]);

        $response->assertOk()
            ->assertJsonPath('format', 'omniscient-diagnostics')
            ->assertJsonPath('formatVersion', 1)
            ->assertJsonPath('server', ['type' => 'plex', 'version' => '1.42.2.10156-f737b826c', 'platform' => 'Linux'])
            ->assertJsonPath('summary', ['libraries' => 3, 'items' => 4, 'requests' => 13, 'truncated' => false]);
        $content = (string) $response->getContent();
        foreach ([
            PlexFixtures::ACCOUNT_TOKEN, 'X-Plex-Token', PlexFixtures::MACHINE_IDENTIFIER, 'Attic Server', 'plex-attic.test',
            '192.168.1.10', 'fd00::10', 'plex.direct', PlexFixtures::PLEX_DIRECT_HASH, 'test-owner', 'owner@example.test',
            '11111111-1111-4111-8111-111111111111', 'viewCount', 'viewOffset', 'lastViewedAt', 'userRating', 'lastRatedAt',
            'skipCount', 'viewedLeafCount',
        ] as $private) {
            expect($content)->not->toContain($private);
        }
        expect(exportedBody($response, '/library/metadata/101')['MediaContainer']['Metadata'][0]['thumb'])
            ->toBe('/library/metadata/101/thumb/1766660000');
    });

    test('anonymize off keeps titles, paths and external IDs', function () {
        fakeAtticServer();

        $response = exportLibraries([$this->music->id => false]);

        $response->assertOk()->assertJsonPath('summary.libraries', 1);
        $tracks = exportedBody($response, '/library/metadata/311/children')['MediaContainer'];
        expect($tracks['grandparentTitle'])->toBe('The Placeholder Band')
            ->and($tracks['Metadata'][1]['originalTitle'])->toBe('Featured Example')
            ->and($tracks['Metadata'][0]['Media'][0]['Part'][0]['file'])->toBe('/media/music/The Placeholder Band/Imaginary Tunes (2020)/01 - First Track.flac')
            ->and($tracks['Metadata'][0]['grandparentGuid'])->toBe('plex://artist/5f0000000000000000000301');
        expect(collect($response->json('responses'))->pluck('path')->all())->not->toContain('/library/sections/1/all');
    });

    test('anonymize replaces titles, people, paths and external IDs consistently and keeps genres', function () {
        fakeAtticServer();

        $response = exportLibraries([$this->movies->id => true, $this->shows->id => true]);

        $response->assertOk();
        $content = (string) $response->getContent();
        foreach ([
            'The Synthetic Signal', 'Fictional Harbor', 'Quiet Orchard', 'Pilot Light', 'Stille Obstgarten', 'Ada Placeholder',
            'Bo Example', 'The Courier', 'Imaginary Pictures', 'Make-Believe Studios', 'Placeholder Mix', 'Testland',
            'tt0000101', '5f0000000000000000000101', '5f0000000000000000000201', 'quiet-orchard', 'metadata-static.plex.tv',
        ] as $original) {
            expect($content)->not->toContain($original);
        }
        expect($content)->toContain('Drama')->toContain('Comedy');

        $sections = exportedBody($response, '/library/sections')['MediaContainer'];
        $movieList = exportedBody($response, '/library/sections/1/all')['MediaContainer'];
        $movie = exportedBody($response, '/library/metadata/101')['MediaContainer']['Metadata'][0];
        $show = exportedBody($response, '/library/metadata/201')['MediaContainer']['Metadata'][0];
        $episode = exportedBody($response, '/library/metadata/211/children')['MediaContainer']['Metadata'][0];
        $movieFolders = substr($sections['Directory'][0]['Location'][0]['path'], 1);

        expect($sections['Directory'])->toHaveCount(2)
            ->and($sections['Directory'][0]['title'])->toBe($movieList['librarySectionTitle'])->toMatch('/^Title \d+$/')
            ->and($sections['Directory'][0]['Location'][0]['path'])->toMatch('#^/Title \d+/Title \d+$#');

        expect($movie['title'])->toBe($movieList['Metadata'][0]['title'])->toMatch('/^Title \d+$/')
            ->and($movie['guid'])->toBe($movieList['Metadata'][0]['guid'])->toMatch('#^plex://movie/\d{24}$#')
            ->and($movie['Guid'][0]['id'])->toBe($movieList['Metadata'][0]['Guid'][0]['id'])->toMatch('#^imdb://tt\d{7}$#')
            ->and($movie['Media'][0]['Part'][0]['file'])->toBe("/{$movieFolders}/{$movie['title']} (2001)/{$movie['title']} (2001).mkv")
            ->and($movie['Media'][0]['Part'][0]['key'])->toMatch('#^/library/parts/10100/1766660000/Title \d+\.mkv$#')
            ->and($movie['Role'][0])->toHaveKeys(['tag', 'role'])->not->toHaveKey('thumb')
            ->and($movie['Role'][0]['tag'])->toMatch('/^Person \d+$/')
            ->and($movie['Genre'][0]['tag'])->toBe('Drama')
            ->and($movie['Media'][0]['videoCodec'])->toBe('hevc')
            ->and($movie['Media'][0]['Part'][0]['size'])->toBe(7650000000)
            ->and($movie['ratingKey'])->toBe('101');

        $audio = $movie['Media'][0]['Part'][0]['Stream'][1];
        expect($audio['title'])->toMatch('/^Stream \d+$/')
            ->and($audio['extendedDisplayTitle'])->toBe("{$audio['title']} (English EAC3 5.1)")
            ->and($audio['languageCode'])->toBe('eng');

        expect($episode['grandparentTitle'])->toBe($show['title'])
            ->and($episode['grandparentGuid'])->toBe($show['guid'])
            ->and($episode['Media'][0]['Part'][0]['file'])->toMatch("#^/Title \\d+/Title \\d+/{$show['title']} \\(2019\\)/Season 01/Title \\d+ \\(2019\\) - S01E01\\.mkv$#")
            ->and($show['Location'][0]['path'])->toMatch("#^/Title \\d+/Title \\d+/{$show['title']} \\(2019\\)$#");
    });

    test('hand-picked items are exported with their children and their library setting', function () {
        fakeAtticServer();
        Http::fake(['http://plex-attic.test:32400/library/metadata/211' => Http::response(['MediaContainer' => ['Metadata' => [
            ['ratingKey' => '211', 'type' => 'season', 'title' => 'Season 1', 'parentTitle' => 'Quiet Orchard', 'leafCount' => 2],
        ]]])]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.diagnostics.export'), [
            'server' => $this->server->id,
            'libraries' => [['id' => $this->shows->id, 'included' => false, 'item_limit' => 10, 'anonymize' => true]],
            'items' => [['rating_key' => '211', 'library_id' => $this->shows->id]],
        ]);

        $response->assertOk()->assertJsonPath('summary.items', 1)->assertJsonPath('summary.libraries', 0);
        expect(exportedBody($response, '/library/sections')['MediaContainer']['Directory'])->toBe([]);
        expect(collect($response->json('responses'))->pluck('path')->all())->toBe([
            '/library/sections',
            '/library/metadata/211',
            '/library/metadata/211/children',
        ]);
        expect((string) $response->getContent())->not->toContain('Pilot Light');
    });

    test('stops at the request cap', function () {
        Http::fake(['http://plex-attic.test:32400/*' => function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/library/sections' => PlexFixtures::response('sections'),
                $path === '/library/sections/2/all' => Http::response(['MediaContainer' => ['Metadata' => array_map(
                    fn (int $show): array => ['ratingKey' => (string) $show, 'type' => 'show', 'title' => "Show {$show}"],
                    range(1000, 1049),
                )]]),
                preg_match('#^/library/metadata/(\d+)/children$#', $path, $matches) === 1 => Http::response(['MediaContainer' => ['Metadata' => array_map(
                    fn (int $season): array => ['ratingKey' => "{$matches[1]}-{$season}", 'type' => 'season', 'leafCount' => 20],
                    range(1, 10),
                )]]),
                str_ends_with($path, '/children') => Http::response(['MediaContainer' => ['Metadata' => [['ratingKey' => '1', 'type' => 'episode']]]]),
                default => Http::response(['MediaContainer' => ['Metadata' => [['ratingKey' => basename($path), 'type' => 'show']]]]),
            };
        }]);

        $response = $this->actingAs($this->admin)->postJson(route('admin.diagnostics.export'), [
            'server' => $this->server->id,
            'libraries' => [['id' => $this->shows->id, 'included' => true, 'item_limit' => 50, 'anonymize' => true]],
        ]);

        $response->assertOk()
            ->assertJsonPath('summary.requests', 300)
            ->assertJsonPath('summary.truncated', true)
            ->assertJsonCount(300, 'responses');
        Http::assertSentCount(300);
    });

    test('a library key that is not a number never goes into a request path', function () {
        $odd = Library::factory()->for($this->server)->create(['key' => '1/../../status']);
        Http::fake(['http://plex-attic.test:32400/library/sections' => PlexFixtures::response('sections')]);

        $response = exportLibraries([$odd->id => true]);

        $response->assertOk()->assertJsonPath('summary.libraries', 0)->assertJsonPath('summary.requests', 1);
        Http::assertSentCount(1);
    });

    test('needs at least one library or item', function () {
        $response = $this->actingAs($this->admin)->postJson(route('admin.diagnostics.export'), [
            'server' => $this->server->id,
            'libraries' => [['id' => $this->movies->id, 'included' => false, 'item_limit' => 10, 'anonymize' => true]],
            'items' => [],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['libraries' => 'Include at least one library or add an item.']);
    });

    test('rejects libraries of another server', function () {
        $otherLibrary = Library::factory()->create();

        $response = $this->actingAs($this->admin)->postJson(route('admin.diagnostics.export'), [
            'server' => $this->server->id,
            'libraries' => [['id' => $otherLibrary->id, 'included' => true, 'item_limit' => 10, 'anonymize' => true]],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors('libraries.0.id');
    });

    test('reports an unreachable server', function () {
        Http::fake(['http://plex-attic.test:32400/library/sections' => Http::failedConnection('cURL error 28: Operation timed out')]);

        $response = exportLibraries([$this->movies->id => true]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['server' => 'Could not reach Attic Server: Timed out.']);
    });
});
