<?php

use App\Enums\LibraryType;
use App\Enums\MediaServerType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\plex\PlexFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00'));
    $this->admin = User::factory()->admin()->create();
});

/**
 * Open the sign-in popup (plex.tv creates PIN 4242, valid until 12:30).
 */
function startPlexSignIn(): void
{
    Http::fake(['https://plex.tv/api/v2/pins?strong=true' => PlexFixtures::response('pin', status: 201)]);

    test()->actingAs(test()->admin)->get(route('admin.servers.link.sign-in'))->assertRedirect();
}

/**
 * Sign in, let plex.tv approve the PIN and list the account's servers.
 */
function signInAndListServers(): void
{
    startPlexSignIn();
    Http::fake([
        'https://plex.tv/api/v2/pins/4242' => PlexFixtures::response('pin', ['authToken' => PlexFixtures::ACCOUNT_TOKEN]),
        'https://clients.plex.tv/api/v2/resources*' => PlexFixtures::response('resources'),
    ]);

    test()->get(route('admin.servers.link'))->assertOk();
}

/**
 * Get to the libraries step through the plex.tv flow, using the local plex.direct address.
 */
function reachLibrariesStep(): void
{
    signInAndListServers();
    test()->post(route('admin.servers.link.server'), ['identifier' => PlexFixtures::MACHINE_IDENTIFIER]);
    Http::fake([
        PlexFixtures::LOCAL_HTTPS.'/' => PlexFixtures::identity(),
        PlexFixtures::LOCAL_HTTPS.'/library/sections' => PlexFixtures::response('sections'),
    ]);
    test()->post(route('admin.servers.link.address'), ['uri' => PlexFixtures::LOCAL_HTTPS])->assertRedirectToRoute('admin.servers.link');
}

describe('sign in', function () {
    test('creates a strong PIN and sends the popup to plex.tv', function () {
        Http::fake(['https://plex.tv/api/v2/pins?strong=true' => PlexFixtures::response('pin', status: 201)]);

        $response = $this->actingAs($this->admin)->get(route('admin.servers.link.sign-in'));

        $location = (string) $response->headers->get('Location');
        expect($location)->toStartWith('https://app.plex.tv/auth#?');
        parse_str(substr($location, strlen('https://app.plex.tv/auth#?')), $parameters);
        expect($parameters['code'])->toBe('synthetic0pin0code0abcdef')
            ->and($parameters['clientID'])->toBe(app(Settings::class)->plexClientIdentifier())
            ->and($parameters['forwardUrl'])->toBe(route('admin.servers.link.signed-in'))
            ->and($parameters['context']['device']['product'])->toBe('Omniscient');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://plex.tv/api/v2/pins?strong=true'
            && $request->hasHeader('Origin', url('/'))
            && $request->hasHeader('Accept', 'application/json')
            && $request->hasHeader('X-Plex-Product', 'Omniscient')
            && $request->hasHeader('X-Plex-Client-Identifier', app(Settings::class)->plexClientIdentifier())
            && ! $request->hasHeader('X-Plex-Token'));
    });

    test('shows an error when plex.tv cannot create a PIN', function () {
        Http::fake(['https://plex.tv/api/v2/pins?strong=true' => Http::failedConnection('cURL error 28: Operation timed out')]);

        $response = $this->actingAs($this->admin)->get(route('admin.servers.link.sign-in'));

        $response->assertRedirectToRoute('admin.servers.link')
            ->assertSessionHasErrors(['link' => 'plex.tv could not be reached: Timed out.']);
    });

    test('the popup lands on a page that needs no props', function () {
        $response = $this->actingAs($this->admin)->get(route('admin.servers.link.signed-in'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/link-server-signed-in'));
    });

    test('the link page starts at sign in', function () {
        $response = $this->actingAs($this->admin)->get(route('admin.servers.link'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/link-server')
            ->where('step', 'sign-in')
            ->where('signIn', ['waiting' => false, 'expiresAt' => null])
            ->where('minimumRoles.0', ['value' => 'guest', 'label' => 'Guest'])
            ->missing('servers'),
        );
    });

    test('keeps waiting while plex.tv has no token for the PIN', function (int $status) {
        startPlexSignIn();
        Http::fake(['https://plex.tv/api/v2/pins/4242' => PlexFixtures::response('pin', status: $status)]);

        $response = $this->get(route('admin.servers.link'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('step', 'sign-in')
            ->where('signIn', ['waiting' => true, 'expiresAt' => '2026-12-25T12:30:00+00:00']),
        );
    })->with([
        'not approved yet' => 200,
        'transient 404 before expiry' => 404,
    ]);

    test('backs off after plex.tv rate limits the PIN check', function () {
        startPlexSignIn();
        Http::fake(['https://plex.tv/api/v2/pins/4242' => Http::response(
            ['errors' => [['code' => 1003, 'message' => 'API rate limit exceeded', 'status' => 429]]],
            429,
            ['Retry-After' => '60'],
        )]);

        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('signIn.waiting', true));
        $this->travel(30)->seconds();
        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('signIn.waiting', true));

        Http::assertSentCount(1);
    });

    test('an expired PIN clears the flow and asks to start over', function () {
        startPlexSignIn();
        $this->travelTo(CarbonImmutable::parse('2026-12-25 12:30:01'));

        $response = $this->get(route('admin.servers.link'));

        $response->assertRedirectToRoute('admin.servers.link')
            ->assertSessionHasErrors(['link' => 'The plex.tv sign-in expired. Start over.']);
        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('signIn.waiting', false));
        Http::assertSentCount(1);
    });
});

describe('server step', function () {
    test('lists the servers on the account once plex.tv approves the PIN', function () {
        MediaServer::factory()->create(['identifier' => PlexFixtures::SHARED_IDENTIFIER]);

        signInAndListServers();
        $response = $this->get(route('admin.servers.link'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('step', 'server')
            ->where('signIn.waiting', false)
            ->has('servers', 2)
            ->where('servers.0', [
                'identifier' => PlexFixtures::MACHINE_IDENTIFIER,
                'name' => 'Attic Server',
                'owned' => true,
                'version' => '1.42.2.10156-f737b826c',
                'platform' => 'Linux',
                'online' => true,
                'linked' => false,
            ])
            ->where('servers.1.identifier', PlexFixtures::SHARED_IDENTIFIER)
            ->where('servers.1.owned', false)
            ->where('servers.1.online', false)
            ->where('servers.1.linked', true),
        );
        $response->assertDontSee(PlexFixtures::ACCOUNT_TOKEN, false)->assertDontSee(PlexFixtures::SHARED_TOKEN, false);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://clients.plex.tv/api/v2/resources')
            && $request->hasHeader('X-Plex-Token', PlexFixtures::ACCOUNT_TOKEN)
            && ! str_contains($request->url(), PlexFixtures::ACCOUNT_TOKEN));
    });

    test('a server that is not on the list is rejected', function () {
        signInAndListServers();

        $response = $this->from(route('admin.servers.link'))->post(route('admin.servers.link.server'), ['identifier' => 'somebody-else']);

        $response->assertSessionHasErrors(['identifier' => 'Choose one of the listed servers.']);
    });
});

describe('address step', function () {
    test('tests every address of the chosen server and recommends the first reachable one in preference order', function () {
        signInAndListServers();
        $this->post(route('admin.servers.link.server'), ['identifier' => PlexFixtures::MACHINE_IDENTIFIER])
            ->assertRedirectToRoute('admin.servers.link');
        Http::fake([
            PlexFixtures::LOCAL_HTTP.'/' => Http::failedConnection('cURL error 28: Connection timed out after 3001 milliseconds'),
            PlexFixtures::LOCAL_HTTPS.'/' => PlexFixtures::identity(),
            PlexFixtures::REMOTE_HTTPS.'/' => PlexFixtures::identity(),
            PlexFixtures::REMOTE_HTTP.'/' => PlexFixtures::identity(PlexFixtures::SHARED_IDENTIFIER),
        ]);

        $response = $this->get(route('admin.servers.link'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('step', 'address')
            ->where('server', [
                'identifier' => PlexFixtures::MACHINE_IDENTIFIER,
                'name' => 'Attic Server',
                'owned' => true,
                'version' => '1.42.2.10156-f737b826c',
                'platform' => 'Linux',
                'linked' => false,
            ])
            ->missing('connections')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('connections', 4)
                ->where('connections.0', [
                    'uri' => PlexFixtures::LOCAL_HTTP,
                    'kind' => 'local',
                    'protocol' => 'http',
                    'reachable' => false,
                    'latencyMs' => null,
                    'error' => 'Timed out.',
                    'recommended' => false,
                ])
                ->where('connections.1.uri', PlexFixtures::LOCAL_HTTPS)
                ->where('connections.1.reachable', true)
                ->where('connections.1.recommended', true)
                ->where('connections.2.uri', PlexFixtures::REMOTE_HTTPS)
                ->where('connections.2.kind', 'remote')
                ->where('connections.2.reachable', true)
                ->where('connections.2.recommended', false)
                ->where('connections.3.uri', PlexFixtures::REMOTE_HTTP)
                ->where('connections.3.reachable', false)
                ->where('connections.3.error', 'A different Plex server answered at this address.'),
            ),
        );
        Http::assertSent(fn (Request $request) => $request->url() === PlexFixtures::LOCAL_HTTPS.'/'
            && $request->hasHeader('X-Plex-Token', PlexFixtures::ACCOUNT_TOKEN));
    });

    test('choosing an address reads the libraries and prefills new ones with sync on and minimum role guest', function () {
        reachLibrariesStep();

        $response = $this->get(route('admin.servers.link'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('step', 'libraries')
            ->where('address', PlexFixtures::LOCAL_HTTPS)
            ->where('server.name', 'Attic Server')
            ->where('libraries', [
                ['key' => '1', 'title' => 'Test Movies', 'type' => 'movie', 'typeLabel' => 'Movies', 'sync' => true, 'minimumRole' => 'guest'],
                ['key' => '2', 'title' => 'Test Shows', 'type' => 'show', 'typeLabel' => 'TV shows', 'sync' => true, 'minimumRole' => 'guest'],
                ['key' => '3', 'title' => 'Test Music', 'type' => 'music', 'typeLabel' => 'Music', 'sync' => true, 'minimumRole' => 'guest'],
            ])
            ->where('unsupportedLibraries', [['title' => 'Test Photos', 'type' => 'photo']]),
        );
        $response->assertDontSee(PlexFixtures::ACCOUNT_TOKEN, false);
    });

    test('an unreachable address is refused with the reason', function () {
        signInAndListServers();
        $this->post(route('admin.servers.link.server'), ['identifier' => PlexFixtures::MACHINE_IDENTIFIER]);
        Http::fake([PlexFixtures::LOCAL_HTTP.'/' => Http::failedConnection('cURL error 7: Failed to connect to 192.168.1.10 port 32400')]);

        $response = $this->from(route('admin.servers.link'))->post(route('admin.servers.link.address'), ['uri' => PlexFixtures::LOCAL_HTTP]);

        $response->assertRedirectToRoute('admin.servers.link')
            ->assertSessionHasErrors(['uri' => 'Omniscient could not reach the server at this address: Connection refused or host unreachable.']);
    });

    test('a certificate error suggests the plex.direct address or http', function () {
        signInAndListServers();
        $this->post(route('admin.servers.link.server'), ['identifier' => PlexFixtures::MACHINE_IDENTIFIER]);
        Http::fake([PlexFixtures::LOCAL_HTTPS.'/' => Http::failedConnection('cURL error 60: SSL certificate problem: unable to get local issuer certificate')]);

        $response = $this->from(route('admin.servers.link'))->post(route('admin.servers.link.address'), ['uri' => PlexFixtures::LOCAL_HTTPS]);

        $response->assertSessionHasErrors(['uri' => 'Omniscient could not reach the server at this address: The TLS certificate is not valid for this address. Use the plex.direct address or http:// instead.']);
    });

    test('relay and unknown addresses cannot be chosen', function (string $uri) {
        signInAndListServers();
        $this->post(route('admin.servers.link.server'), ['identifier' => PlexFixtures::MACHINE_IDENTIFIER]);

        $response = $this->from(route('admin.servers.link'))->post(route('admin.servers.link.address'), ['uri' => $uri]);

        $response->assertSessionHasErrors(['uri' => 'Choose one of the listed addresses.']);
    })->with([
        'relay' => 'https://198-51-100-20.'.PlexFixtures::PLEX_DIRECT_HASH.'.plex.direct:8443',
        'unknown' => 'http://elsewhere.test:32400',
    ]);
});

describe('manual link', function () {
    test('reads the server with the given URL and token and skips to the libraries', function () {
        Http::fake([
            'http://plex-attic.test:32400/' => PlexFixtures::identity(),
            'http://plex-attic.test:32400/library/sections' => PlexFixtures::response('sections'),
        ]);

        $response = $this->actingAs($this->admin)->post(route('admin.servers.link.manual'), [
            'url' => 'http://plex-attic.test:32400/',
            'token' => 'synthetic-manual-token',
        ]);

        $response->assertRedirectToRoute('admin.servers.link');
        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page
            ->where('step', 'libraries')
            ->where('address', 'http://plex-attic.test:32400')
            ->where('server.owned', null)
            ->has('libraries', 3),
        );
        Http::assertSent(fn (Request $request) => $request->url() === 'http://plex-attic.test:32400/'
            && $request->hasHeader('X-Plex-Token', 'synthetic-manual-token'));
    });

    test('a rejected token is reported on the token field', function () {
        Http::fake(['http://plex-attic.test:32400/' => Http::response('Unauthorized', 401)]);

        $response = $this->actingAs($this->admin)->from(route('admin.servers.link'))->post(route('admin.servers.link.manual'), [
            'url' => 'http://plex-attic.test:32400',
            'token' => 'synthetic-wrong-token',
        ]);

        $response->assertSessionHasErrors(['token' => 'Plex rejected this token.'])->assertSessionDoesntHaveErrors('url');
        expect(session()->getOldInput('token'))->toBeNull();
    });

    test('an address without a Plex server is reported on the url field', function ($fake, string $reason) {
        Http::fake(['http://plex-attic.test:32400/' => $fake]);

        $response = $this->actingAs($this->admin)->from(route('admin.servers.link'))->post(route('admin.servers.link.manual'), [
            'url' => 'http://plex-attic.test:32400',
            'token' => 'synthetic-manual-token',
        ]);

        $response->assertSessionHasErrors(['url' => "Omniscient could not reach a Plex server at this address: {$reason}"]);
    })->with([
        'unreachable' => [fn () => Http::failedConnection(), 'The host name could not be resolved.'],
        'not a Plex server' => [fn () => Http::response('<html>Router login</html>'), 'This address did not answer like a Plex Media Server.'],
        'starting up' => [fn () => PlexFixtures::response('maintenance', status: 503), 'The server is starting up or under maintenance. Try again shortly.'],
    ]);

    test('an address with a query string, fragment or user info is refused before any request', function (string $url) {
        $response = $this->actingAs($this->admin)->from(route('admin.servers.link'))->post(route('admin.servers.link.manual'), [
            'url' => $url,
            'token' => 'synthetic-manual-token',
        ]);

        $response->assertSessionHasErrors(['url' => 'Enter only the server address, for example http://192.168.1.10:32400. Put the token in the token field.']);
        Http::assertNothingSent();
    })->with([
        'query string' => 'http://plex-attic.test:32400/?X-Plex-Token=synthetic-pasted-token',
        'fragment' => 'http://plex-attic.test:32400/#token',
        'user info' => 'http://someone:secret@plex-attic.test:32400',
    ]);

    test('the address is stored as scheme, host, port and path only', function () {
        Http::fake([
            'http://plex-attic.test:32400/plex/' => PlexFixtures::identity(),
            'http://plex-attic.test:32400/plex/library/sections' => PlexFixtures::response('sections'),
        ]);

        $this->actingAs($this->admin)->post(route('admin.servers.link.manual'), [
            'url' => ' HTTP://plex-attic.test:32400/plex/ ',
            'token' => 'synthetic-manual-token',
        ])->assertRedirectToRoute('admin.servers.link');

        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('address', 'http://plex-attic.test:32400/plex'));
    });

    test('only http and https addresses are accepted', function () {
        $response = $this->actingAs($this->admin)->from(route('admin.servers.link'))->post(route('admin.servers.link.manual'), [
            'url' => 'ftp://plex-attic.test',
            'token' => 'synthetic-manual-token',
        ]);

        $response->assertSessionHasErrors(['url' => 'Enter a full address starting with http:// or https://.']);
    });
});

describe('store', function () {
    test('links the server with its access token encrypted and the chosen library settings', function () {
        reachLibrariesStep();

        $response = $this->post(route('admin.servers.link.store'), ['libraries' => [
            ['key' => '1', 'sync' => '1', 'minimum_role' => 'guest'],
            ['key' => '2', 'sync' => '0', 'minimum_role' => 'user'],
            ['key' => '3', 'sync' => '1', 'minimum_role' => 'admin'],
        ]]);

        $response->assertRedirectToRoute('admin.servers.index')->assertSessionHas('status', 'server-linked');
        $server = MediaServer::query()->sole();
        expect($server->type)->toBe(MediaServerType::Plex)
            ->and($server->identifier)->toBe(PlexFixtures::MACHINE_IDENTIFIER)
            ->and($server->name)->toBe('Attic Server')
            ->and($server->base_url)->toBe(PlexFixtures::LOCAL_HTTPS)
            ->and($server->owned)->toBeTrue()
            ->and($server->access_token)->toBe(PlexFixtures::ACCOUNT_TOKEN)
            ->and($server->last_seen_at?->toDateTimeString())->toBe('2026-12-25 12:00:00')
            ->and(DB::table('media_servers')->value('access_token'))->not->toBe(PlexFixtures::ACCOUNT_TOKEN);
        expect($server->libraries()->orderBy('key')->get()->map(fn (Library $library) => [
            $library->key, $library->title, $library->type, $library->sync_enabled, $library->minimum_role,
        ])->all())->toBe([
            ['1', 'Test Movies', LibraryType::Movie, true, MinimumRole::Guest],
            ['2', 'Test Shows', LibraryType::Show, false, MinimumRole::User],
            ['3', 'Test Music', LibraryType::Music, true, MinimumRole::Admin],
        ]);
        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('step', 'sign-in'));
    });

    test('rejects libraries that are not on the server', function () {
        reachLibrariesStep();

        $response = $this->from(route('admin.servers.link'))->post(route('admin.servers.link.store'), ['libraries' => [
            ['key' => '4', 'sync' => '1', 'minimum_role' => 'guest'],
        ]]);

        $response->assertSessionHasErrors(['libraries.0.key' => 'This library is not on the server.']);
        expect(MediaServer::query()->count())->toBe(0);
    });

    test('re-linking a server updates it, keeps library settings and removes vanished libraries', function () {
        $server = MediaServer::factory()->create(['identifier' => PlexFixtures::MACHINE_IDENTIFIER, 'name' => 'Old Name', 'owned' => true]);
        Library::factory()->for($server)->create(['key' => '1', 'title' => 'Old Movies', 'sync_enabled' => false, 'minimum_role' => MinimumRole::Admin]);
        Library::factory()->for($server)->create(['key' => '99', 'title' => 'Gone']);
        Http::fake([
            'http://plex-attic.test:32400/' => PlexFixtures::identity(),
            'http://plex-attic.test:32400/library/sections' => PlexFixtures::response('sections'),
        ]);
        $this->actingAs($this->admin)->post(route('admin.servers.link.manual'), ['url' => 'http://plex-attic.test:32400', 'token' => 'synthetic-new-token']);

        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page
            ->where('server.linked', true)
            ->where('libraries.0', ['key' => '1', 'title' => 'Test Movies', 'type' => 'movie', 'typeLabel' => 'Movies', 'sync' => false, 'minimumRole' => 'admin'])
            ->where('libraries.1.sync', true),
        );
        $response = $this->post(route('admin.servers.link.store'), ['libraries' => [
            ['key' => '1', 'sync' => '0', 'minimum_role' => 'admin'],
            ['key' => '2', 'sync' => '1', 'minimum_role' => 'guest'],
        ]]);

        $response->assertRedirectToRoute('admin.servers.index')->assertSessionHas('status', 'server-updated');
        $server->refresh();
        expect(MediaServer::query()->count())->toBe(1)
            ->and($server->name)->toBe('Attic Server')
            ->and($server->base_url)->toBe('http://plex-attic.test:32400')
            ->and($server->access_token)->toBe('synthetic-new-token')
            ->and($server->owned)->toBeTrue()
            ->and($server->libraries()->orderBy('key')->pluck('key')->all())->toBe(['1', '2', '3']);
        $movies = $server->libraries()->where('key', '1')->sole();
        expect($movies->title)->toBe('Test Movies')
            ->and($movies->sync_enabled)->toBeFalse()
            ->and($movies->minimum_role)->toBe(MinimumRole::Admin);
        expect($server->libraries()->where('key', '3')->sole()->sync_enabled)->toBeFalse();
    });
});

describe('cancel', function () {
    test('clears the flow and returns to the servers page', function () {
        signInAndListServers();

        $response = $this->delete(route('admin.servers.link.cancel'));

        $response->assertRedirectToRoute('admin.servers.index');
        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('step', 'sign-in'));
    });

    test('start over clears the flow and returns to sign in', function () {
        signInAndListServers();

        $response = $this->delete(route('admin.servers.link.cancel'), ['restart' => 1]);

        $response->assertRedirectToRoute('admin.servers.link');
        $this->get(route('admin.servers.link'))->assertInertia(fn (Assert $page) => $page->where('step', 'sign-in'));
    });
});

test('steps reached in the wrong order send the admin back to the start', function (string $route, array $data) {
    $response = $this->actingAs($this->admin)->post(route($route), $data);

    $response->assertRedirectToRoute('admin.servers.link')
        ->assertSessionHasErrors(['link' => 'This step is no longer available. Start over.']);
    expect(MediaServer::query()->count())->toBe(0);
})->with([
    'server without sign-in' => ['admin.servers.link.server', ['identifier' => PlexFixtures::MACHINE_IDENTIFIER]],
    'address without a server' => ['admin.servers.link.address', ['uri' => PlexFixtures::LOCAL_HTTP]],
    'store without libraries' => ['admin.servers.link.store', ['libraries' => []]],
]);
