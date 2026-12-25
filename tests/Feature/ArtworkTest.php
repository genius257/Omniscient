<?php

use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\Artwork\ArtworkCache;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const ARTWORK_BASE_URL = 'http://plex-artwork.test:32400';
const ARTWORK_TOKEN = 'synthetic-artwork-token';
const ARTWORK_TRANSCODER = ARTWORK_BASE_URL.'/photo/:/transcode*';
const ARTWORK_THUMB = '/library/metadata/4242/thumb/1700000000';

/** A 2x3 PNG generated for these tests. */
const ARTWORK_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAIAAAA2iEnWAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFElEQVQImWOUs6lgYGBgYmBgQFAAD5AA2Ei4FScAAAAASUVORK5CYII=';

/** A 2x3 WebP generated for these tests. */
const ARTWORK_WEBP = 'UklGRjYAAABXRUJQVlA4ICoAAACQAQCdASoCAAMAAUAmJaACdLoAA5gA/vfEX/8bx4FeS7K/+tQjDmQgAAA=';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
});

/**
 * An item with a poster and a background in a synced library on a synthetic server.
 *
 * @param  array<string, mixed>  $library
 * @param  array<string, mixed>  $item
 */
function artworkItem(array $library = [], array $item = []): MediaItem
{
    $server = MediaServer::factory()->create(['base_url' => ARTWORK_BASE_URL, 'access_token' => ARTWORK_TOKEN]);

    return MediaItem::factory()
        ->for(Library::factory()->for($server)->create($library))
        ->create(['thumb' => ARTWORK_THUMB, 'art' => '/library/metadata/4242/art/1700000000', ...$item]);
}

/**
 * The cache file of an image, as the cache names it.
 */
function artworkCacheFile(MediaItem $item, string $path, string $kind, int $width, string $extension): string
{
    return "artwork/{$item->library->media_server_id}/".sha1("{$path}|{$kind}|{$width}").".{$extension}";
}

test('only images anyone may see are cacheable by shared caches', function (bool $guestBrowsing, MinimumRole $minimumRole, string $cacheControl) {
    app(Settings::class)->setGuestBrowsing($guestBrowsing);
    $item = artworkItem(['minimum_role' => $minimumRole]);
    Http::fake([ARTWORK_TRANSCODER => Http::response("\xFF\xD8\xFF\xD9", 200, ['Content-Type' => 'image/jpeg'])]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('artwork', [$item, 'thumb']))
        ->assertOk()
        ->assertHeader('Cache-Control', $cacheControl);
})->with([
    'guest library, guest browsing on' => [true, MinimumRole::Guest, 'max-age=86400, public'],
    'guest library, guest browsing off' => [false, MinimumRole::Guest, 'max-age=86400, private'],
    'user library, guest browsing on' => [true, MinimumRole::User, 'max-age=86400, private'],
    'admin library, guest browsing on' => [true, MinimumRole::Admin, 'max-age=86400, private'],
]);

function artworkViewer(string $role): ?User
{
    return match ($role) {
        'guest' => null,
        'user' => User::factory()->create(),
        'admin' => User::factory()->admin()->create(),
    };
}

test('fetches a poster through the photo transcoder with the token only in a header and caches it', function (string $contentType, string $bytes, string $extension) {
    $item = artworkItem();
    Http::fake([ARTWORK_TRANSCODER => Http::response($bytes, 200, ['Content-Type' => $contentType])]);

    $response = $this->actingAs(User::factory()->create())->get(route('artwork', [$item, 'thumb']));

    $file = artworkCacheFile($item, ARTWORK_THUMB, 'thumb', 320, $extension);
    $response->assertOk()
        ->assertHeader('Content-Type', $contentType)
        ->assertHeader('Cache-Control', 'max-age=86400, private')
        ->assertHeader('ETag', '"'.basename($file).'"');
    expect($response->getContent())->toBe($bytes)
        ->and(json_encode($response->headers->all()))->not->toContain('plex-artwork.test')->not->toContain(ARTWORK_TOKEN);
    Http::assertSent(fn (Request $request) => $request->url() === ARTWORK_BASE_URL.'/photo/:/transcode?url=%2Flibrary%2Fmetadata%2F4242%2Fthumb%2F1700000000&width=320&height=480&minSize=1&upscale=1'
        && $request->hasHeader('X-Plex-Token', ARTWORK_TOKEN));
    Storage::disk('local')->assertExists($file);
    expect(Storage::disk('local')->get($file))->toBe($bytes)
        ->and(Storage::disk('local')->allFiles('artwork'))->toBe([$file]);
})->with([
    'png' => ['image/png', base64_decode(ARTWORK_PNG), 'png'],
    'webp' => ['image/webp', base64_decode(ARTWORK_WEBP), 'webp'],
    'jpeg (markers only)' => ['image/jpeg', "\xFF\xD8\xFF\xD9", 'jpg'],
]);

test('serves a cached image without asking the server again', function () {
    $item = artworkItem();
    Http::fake([ARTWORK_TRANSCODER => Http::response(base64_decode(ARTWORK_PNG), 200, ['Content-Type' => 'image/png'])]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('artwork', [$item, 'thumb']))->assertOk();

    $response = $this->actingAs($user)->get(route('artwork', [$item, 'thumb']));

    $response->assertOk()->assertHeader('Content-Type', 'image/png');
    expect($response->getContent())->toBe(base64_decode(ARTWORK_PNG));
    Http::assertSentCount(1);
});

test('caches changed artwork under a new file', function () {
    $item = artworkItem();
    Http::fake([ARTWORK_TRANSCODER => Http::response(base64_decode(ARTWORK_PNG), 200, ['Content-Type' => 'image/png'])]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('artwork', [$item, 'thumb']))->assertOk();
    $item->update(['thumb' => '/library/metadata/4242/thumb/1800000000']);

    $this->actingAs($user)->get(route('artwork', [$item, 'thumb']))->assertOk();

    Http::assertSentCount(2);
    Storage::disk('local')->assertExists(artworkCacheFile($item, '/library/metadata/4242/thumb/1800000000', 'thumb', 320, 'png'));
});

test('snaps the requested width up and sizes backgrounds 16:9', function () {
    $item = artworkItem();
    Http::fake([ARTWORK_TRANSCODER => Http::response(base64_decode(ARTWORK_PNG), 200, ['Content-Type' => 'image/png'])]);

    $response = $this->actingAs(User::factory()->create())->get(route('artwork', [$item, 'art', 'width' => 500]));

    $response->assertOk();
    Http::assertSent(fn (Request $request) => $request->url() === ARTWORK_BASE_URL.'/photo/:/transcode?url=%2Flibrary%2Fmetadata%2F4242%2Fart%2F1700000000&width=640&height=360&minSize=1&upscale=1');
    Storage::disk('local')->assertExists(artworkCacheFile($item, '/library/metadata/4242/art/1700000000', 'art', 640, 'png'));
});

test('returns 404 without asking the server when the item has no image of that kind', function () {
    $item = artworkItem(item: ['art' => null]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('artwork', [$item, 'art']));

    $response->assertNotFound();
    Http::assertNothingSent();
});

test('returns 404 without asking the server when the library is not synced', function () {
    $item = artworkItem(['sync_enabled' => false]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('artwork', [$item, 'thumb']));

    $response->assertNotFound();
    Http::assertNothingSent();
});

test('serves artwork only to viewers the library minimum role allows', function (MinimumRole $minimumRole, string $viewer, bool $allowed) {
    app(Settings::class)->setGuestBrowsing(true);
    $item = artworkItem(['minimum_role' => $minimumRole]);
    Http::fake([ARTWORK_TRANSCODER => Http::response(base64_decode(ARTWORK_PNG), 200, ['Content-Type' => 'image/png'])]);
    $user = artworkViewer($viewer);

    if ($user !== null) {
        $this->actingAs($user);
    }

    $response = $this->get(route('artwork', [$item, 'thumb']));

    $response->assertStatus($allowed ? 200 : 404);
    Http::assertSentCount($allowed ? 1 : 0);
})->with([
    'guest library, guest' => [MinimumRole::Guest, 'guest', true],
    'guest library, user' => [MinimumRole::Guest, 'user', true],
    'guest library, admin' => [MinimumRole::Guest, 'admin', true],
    'user library, guest' => [MinimumRole::User, 'guest', false],
    'user library, user' => [MinimumRole::User, 'user', true],
    'user library, admin' => [MinimumRole::User, 'admin', true],
    'admin library, guest' => [MinimumRole::Admin, 'guest', false],
    'admin library, user' => [MinimumRole::Admin, 'user', false],
    'admin library, admin' => [MinimumRole::Admin, 'admin', true],
]);

test('returns 404 and caches nothing when the server does not return a usable image', function (Closure $answer) {
    $item = artworkItem();
    Http::fake([ARTWORK_TRANSCODER => $answer]);

    $response = $this->actingAs(User::factory()->create())->get(route('artwork', [$item, 'thumb']));

    $response->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'not an image' => fn () => Http::response('<html>Synthetic</html>', 200, ['Content-Type' => 'text/html']),
    'unsupported image type' => fn () => Http::response('GIF89a', 200, ['Content-Type' => 'image/gif']),
    'empty image' => fn () => Http::response('', 200, ['Content-Type' => 'image/png']),
    'error status' => fn () => Http::response(base64_decode(ARTWORK_PNG), 500, ['Content-Type' => 'image/png']),
    'over 10 MB' => fn () => Http::response(str_repeat("\0", ArtworkCache::MAX_BYTES + 1), 200, ['Content-Type' => 'image/jpeg']),
    'unreachable server' => fn () => Http::failedConnection(),
]);

test('redirects guests to the login page when guest browsing is off', function () {
    $item = artworkItem();

    $response = $this->get(route('artwork', [$item, 'thumb']));

    $response->assertRedirect(route('login'));
    Http::assertNothingSent();
});

test('answers 304 when the browser already has the image', function () {
    $item = artworkItem();
    $file = artworkCacheFile($item, ARTWORK_THUMB, 'thumb', 320, 'png');
    Storage::disk('local')->put($file, base64_decode(ARTWORK_PNG));

    $response = $this->actingAs(User::factory()->create())
        ->get(route('artwork', [$item, 'thumb']), ['If-None-Match' => '"'.basename($file).'"']);

    $response->assertStatus(304)->assertHeader('ETag', '"'.basename($file).'"');
    expect($response->getContent())->toBe('');
    Http::assertNothingSent();
});
