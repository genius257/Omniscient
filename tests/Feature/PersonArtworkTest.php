<?php

use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemPerson;
use App\Models\MediaServer;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const PERSON_PHOTO_BASE_URL = 'http://plex-people.test:32400';
const PERSON_PHOTO_TOKEN = 'synthetic-people-token';
const PERSON_PHOTO_TRANSCODER = PERSON_PHOTO_BASE_URL.'/photo/:/transcode*';
const PERSON_PHOTO_THUMB = 'https://metadata.example.test/people/ada-placeholder.jpg';

/** A 2x3 PNG generated for these tests. */
const PERSON_PHOTO_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAIAAAA2iEnWAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFElEQVQImWOUs6lgYGBgYmBgQFAAD5AA2Ei4FScAAAAASUVORK5CYII=';

beforeEach(function () {
    Http::preventStrayRequests();
    Storage::fake('local');
});

/**
 * A synthetic server with the test address and token.
 */
function personPhotoServer(): MediaServer
{
    return MediaServer::factory()->create(['base_url' => PERSON_PHOTO_BASE_URL, 'access_token' => PERSON_PHOTO_TOKEN]);
}

/**
 * An actor on a new item in a new synced library of the server.
 *
 * @param  array<string, mixed>  $library
 */
function personPhotoActor(MediaServer $server, ?string $thumb = PERSON_PHOTO_THUMB, array $library = []): MediaItemPerson
{
    $item = MediaItem::factory()->for(Library::factory()->for($server)->create($library))->create();

    return MediaItemPerson::query()->create(['media_item_id' => $item->id, 'kind' => 'actor', 'name' => 'Ada Placeholder', 'thumb' => $thumb, 'position' => 0]);
}

/**
 * The cache file of a photo, as the cache names it.
 */
function personPhotoCacheFile(MediaServer $server, string $thumb, string $extension = 'png'): string
{
    return "artwork/{$server->id}/".sha1("{$thumb}|person|96").".{$extension}";
}

function personPhotoResponse(): Closure
{
    return fn () => Http::response(base64_decode(PERSON_PHOTO_PNG), 200, ['Content-Type' => 'image/png']);
}

test('fetches a photo through the item server transcoder with the token only in a header and caches it', function (string $thumb, string $encodedThumb) {
    $server = personPhotoServer();
    $person = personPhotoActor($server, $thumb);
    Http::fake([PERSON_PHOTO_TRANSCODER => personPhotoResponse()]);

    $response = $this->actingAs(User::factory()->create())->get(route('artwork.person', $person));

    $file = personPhotoCacheFile($server, $thumb);
    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'max-age=86400, private')
        ->assertHeader('ETag', '"'.basename($file).'"');
    expect($response->getContent())->toBe(base64_decode(PERSON_PHOTO_PNG))
        ->and(json_encode($response->headers->all()))->not->toContain('plex-people.test')->not->toContain(PERSON_PHOTO_TOKEN);
    Http::assertSent(fn (Request $request) => $request->url() === PERSON_PHOTO_BASE_URL."/photo/:/transcode?url={$encodedThumb}&width=96&height=96&minSize=1&upscale=1"
        && $request->hasHeader('X-Plex-Token', PERSON_PHOTO_TOKEN));
    expect(Storage::disk('local')->allFiles('artwork'))->toBe([$file]);
})->with([
    'remote URL' => [PERSON_PHOTO_THUMB, 'https%3A%2F%2Fmetadata.example.test%2Fpeople%2Fada-placeholder.jpg'],
    'server path' => ['/library/metadata/4242/people/7/thumb/1700000000', '%2Flibrary%2Fmetadata%2F4242%2Fpeople%2F7%2Fthumb%2F1700000000'],
]);

test('fetches a photo shared by people on several items of a server only once', function () {
    $server = personPhotoServer();
    $first = personPhotoActor($server);
    $second = personPhotoActor($server);
    Http::fake([PERSON_PHOTO_TRANSCODER => personPhotoResponse()]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('artwork.person', $first))->assertOk();

    $response = $this->actingAs($user)->get(route('artwork.person', $second));

    $response->assertOk()->assertHeader('Content-Type', 'image/png');
    expect($response->getContent())->toBe(base64_decode(PERSON_PHOTO_PNG));
    Http::assertSentCount(1);
});

test('caches the same photo separately per server', function () {
    $first = personPhotoActor(personPhotoServer(), '/library/metadata/1/thumb/1700000000');
    $otherServer = personPhotoServer();
    $second = personPhotoActor($otherServer, '/library/metadata/1/thumb/1700000000');
    Http::fake([PERSON_PHOTO_TRANSCODER => personPhotoResponse()]);
    $user = User::factory()->create();
    $this->actingAs($user)->get(route('artwork.person', $first))->assertOk();

    $this->actingAs($user)->get(route('artwork.person', $second))->assertOk();

    Http::assertSentCount(2);
    Storage::disk('local')->assertExists(personPhotoCacheFile($otherServer, '/library/metadata/1/thumb/1700000000'));
});

test('serves photos only of people in libraries the viewer may see', function (array $library, string $viewer, int $status) {
    app(Settings::class)->setGuestBrowsing(true);
    $person = personPhotoActor(personPhotoServer(), library: $library);
    Http::fake([PERSON_PHOTO_TRANSCODER => personPhotoResponse()]);

    if ($viewer !== 'guest') {
        $this->actingAs($viewer === 'admin' ? User::factory()->admin()->create() : User::factory()->create());
    }

    $response = $this->get(route('artwork.person', $person));

    $response->assertStatus($status);
    Http::assertSentCount($status === 200 ? 1 : 0);
})->with([
    'guest library, guest' => [['minimum_role' => MinimumRole::Guest], 'guest', 200],
    'user library, guest' => [['minimum_role' => MinimumRole::User], 'guest', 404],
    'user library, user' => [['minimum_role' => MinimumRole::User], 'user', 200],
    'admin library, user' => [['minimum_role' => MinimumRole::Admin], 'user', 404],
    'admin library, admin' => [['minimum_role' => MinimumRole::Admin], 'admin', 200],
    'library not synced, admin' => [['sync_enabled' => false], 'admin', 404],
]);

test('only photos anyone may see are cacheable by shared caches', function (bool $guestBrowsing, MinimumRole $minimumRole, string $cacheControl) {
    app(Settings::class)->setGuestBrowsing($guestBrowsing);
    $person = personPhotoActor(personPhotoServer(), library: ['minimum_role' => $minimumRole]);
    Http::fake([PERSON_PHOTO_TRANSCODER => personPhotoResponse()]);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('artwork.person', $person))
        ->assertOk()
        ->assertHeader('Cache-Control', $cacheControl);
})->with([
    'guest library, guest browsing on' => [true, MinimumRole::Guest, 'max-age=86400, public'],
    'guest library, guest browsing off' => [false, MinimumRole::Guest, 'max-age=86400, private'],
    'user library, guest browsing on' => [true, MinimumRole::User, 'max-age=86400, private'],
]);

test('redirects guests to the login page when guest browsing is off', function () {
    $person = personPhotoActor(personPhotoServer());

    $response = $this->get(route('artwork.person', $person));

    $response->assertRedirect(route('login'));
    Http::assertNothingSent();
});

test('returns 404 without asking the server when the person has no photo', function () {
    $person = personPhotoActor(personPhotoServer(), thumb: null);

    $response = $this->actingAs(User::factory()->create())->get(route('artwork.person', $person));

    $response->assertNotFound();
    Http::assertNothingSent();
});

test('returns 404 and caches nothing when the server does not deliver a usable photo', function (Closure $answer) {
    $person = personPhotoActor(personPhotoServer());
    Http::fake([PERSON_PHOTO_TRANSCODER => $answer]);

    $response = $this->actingAs(User::factory()->create())->get(route('artwork.person', $person));

    $response->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'error status (remote photo gone)' => fn () => Http::response('', 404),
    'server error' => fn () => Http::response(base64_decode(PERSON_PHOTO_PNG), 500, ['Content-Type' => 'image/png']),
    'not an image' => fn () => Http::response('<html>Synthetic</html>', 200, ['Content-Type' => 'text/html']),
    'unreachable server' => fn () => Http::failedConnection(),
]);

test('answers 304 when the browser already has the photo', function () {
    $server = personPhotoServer();
    $person = personPhotoActor($server);
    $file = personPhotoCacheFile($server, PERSON_PHOTO_THUMB);
    Storage::disk('local')->put($file, base64_decode(PERSON_PHOTO_PNG));

    $response = $this->actingAs(User::factory()->create())
        ->get(route('artwork.person', $person), ['If-None-Match' => '"'.basename($file).'"']);

    $response->assertStatus(304)->assertHeader('ETag', '"'.basename($file).'"');
    Http::assertNothingSent();
});
