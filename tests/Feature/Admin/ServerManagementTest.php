<?php

use App\Enums\LibraryType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\plex\PlexFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00'));
    $this->admin = User::factory()->admin()->create();
});

describe('index', function () {
    test('lists servers with their libraries and never their tokens', function () {
        $server = MediaServer::factory()->create([
            'name' => 'Attic Server',
            'base_url' => 'http://plex-attic.test:32400',
            'access_token' => 'synthetic-stored-token',
            'owned' => false,
            'last_seen_at' => CarbonImmutable::parse('2026-12-24 08:00:00'),
        ]);
        Library::factory()->for($server)->ofType(LibraryType::Show)->create(['title' => 'Test Shows', 'sync_enabled' => false, 'minimum_role' => MinimumRole::User]);
        Library::factory()->for($server)->create(['title' => 'Test Movies']);

        $response = $this->actingAs($this->admin)->get(route('admin.servers.index'));

        $response->assertOk()
            ->assertDontSee('synthetic-stored-token', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/servers')
                ->has('servers', 1)
                ->where('servers.0.id', $server->id)
                ->where('servers.0.name', 'Attic Server')
                ->where('servers.0.address', 'http://plex-attic.test:32400')
                ->where('servers.0.owned', false)
                ->where('servers.0.lastSeenAt', '2026-12-24T08:00:00+00:00')
                ->where('servers.0.libraries.0.title', 'Test Movies')
                ->where('servers.0.libraries.1', [
                    'id' => $server->libraries()->where('title', 'Test Shows')->value('id'),
                    'title' => 'Test Shows',
                    'type' => 'show',
                    'typeLabel' => 'TV shows',
                    'syncEnabled' => false,
                    'minimumRole' => 'user',
                    'lastSyncedAt' => null,
                ])
                ->has('minimumRoles', 3)
                ->missing('statuses'),
            );
    });

    test('checks every server for the deferred statuses and records when it was last seen', function () {
        $online = MediaServer::factory()->create([
            'identifier' => PlexFixtures::MACHINE_IDENTIFIER,
            'base_url' => 'http://plex-attic.test:32400',
            'access_token' => 'synthetic-attic-token',
            'version' => '1.40.0.7998-c29d4c0c8',
        ]);
        $offline = MediaServer::factory()->create(['base_url' => 'http://plex-cellar.test:32400']);
        Http::fake([
            'http://plex-attic.test:32400/' => PlexFixtures::identity(),
            'http://plex-cellar.test:32400/' => Http::failedConnection('cURL error 28: Connection timed out after 3001 milliseconds'),
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.servers.index'));

        $response->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where("statuses.{$online->id}.online", true)
            ->where("statuses.{$online->id}.error", null)
            ->where("statuses.{$offline->id}", ['online' => false, 'latencyMs' => null, 'error' => 'Timed out.']),
        ));
        expect($online->fresh()?->last_seen_at?->toDateTimeString())->toBe('2026-12-25 12:00:00')
            ->and($online->fresh()?->version)->toBe('1.42.2.10156-f737b826c')
            ->and($offline->fresh()?->last_seen_at)->toBeNull();
        Http::assertSent(fn (Request $request) => $request->url() === 'http://plex-attic.test:32400/'
            && $request->hasHeader('X-Plex-Token', 'synthetic-attic-token'));
    });

    test('a server answering with another identity is offline', function () {
        $server = MediaServer::factory()->create(['base_url' => 'http://plex-attic.test:32400']);
        Http::fake(['http://plex-attic.test:32400/' => PlexFixtures::identity(PlexFixtures::SHARED_IDENTIFIER)]);

        $response = $this->actingAs($this->admin)->get(route('admin.servers.index'));

        $response->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where("statuses.{$server->id}.online", false)
            ->where("statuses.{$server->id}.error", 'A different Plex server answered at this address.'),
        ));
    });
});

describe('refresh libraries', function () {
    test('adds new libraries with sync off, updates titles and removes vanished ones', function () {
        $server = MediaServer::factory()->create(['base_url' => 'http://plex-attic.test:32400']);
        $movies = Library::factory()->for($server)->create(['key' => '1', 'title' => 'Old Title', 'sync_enabled' => true, 'minimum_role' => MinimumRole::User]);
        Library::factory()->for($server)->create(['key' => '99', 'title' => 'Gone']);
        Http::fake(['http://plex-attic.test:32400/library/sections' => PlexFixtures::response('sections')]);

        $response = $this->actingAs($this->admin)
            ->from(route('admin.servers.index'))
            ->post(route('admin.servers.libraries.refresh', $server));

        $response->assertRedirectToRoute('admin.servers.index')->assertSessionHas('status', 'libraries-refreshed');
        expect($server->libraries()->orderBy('key')->get()->map(fn (Library $library) => [
            $library->key, $library->title, $library->sync_enabled, $library->minimum_role,
        ])->all())->toBe([
            ['1', 'Test Movies', true, MinimumRole::User],
            ['2', 'Test Shows', false, MinimumRole::Guest],
            ['3', 'Test Music', false, MinimumRole::Guest],
        ]);
        expect($movies->fresh()?->id)->toBe($movies->id);
    });

    test('reports an unreachable server on the server key', function () {
        $server = MediaServer::factory()->create(['name' => 'Attic Server', 'base_url' => 'http://plex-attic.test:32400']);
        $library = Library::factory()->for($server)->create(['key' => '1']);
        Http::fake(['http://plex-attic.test:32400/library/sections' => Http::failedConnection('cURL error 28: Operation timed out')]);

        $response = $this->actingAs($this->admin)
            ->from(route('admin.servers.index'))
            ->post(route('admin.servers.libraries.refresh', $server));

        $response->assertRedirectToRoute('admin.servers.index')
            ->assertSessionHasErrors(['server' => 'Could not reach Attic Server: Timed out.']);
        expect($library->fresh())->not->toBeNull();
    });
});

test('unlinking a server forgets it and its libraries', function () {
    $server = MediaServer::factory()->create();
    Library::factory()->for($server)->count(2)->create();

    $response = $this->actingAs($this->admin)->delete(route('admin.servers.destroy', $server));

    $response->assertRedirectToRoute('admin.servers.index')->assertSessionHas('status', 'server-removed');
    expect(MediaServer::query()->count())->toBe(0)
        ->and(Library::query()->count())->toBe(0);
});
