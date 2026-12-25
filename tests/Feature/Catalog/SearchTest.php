<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemPerson;
use App\Models\MediaItemTag;
use App\Models\MediaServer;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->viewer = User::factory()->create();
    $this->server = MediaServer::factory()->create(['name' => 'Attic']);
    $this->movies = Library::factory()->for($this->server)->create(['title' => 'Movies']);
    $this->shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create(['title' => 'TV']);
    $this->music = Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['title' => 'Music']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function searchItem(Library $library, MediaItemType $type, string $title, array $attributes = []): MediaItem
{
    return MediaItem::factory()->for($library)->ofType($type)->create(['title' => $title, 'title_sort' => $title, 'thumb' => null, ...$attributes]);
}

/**
 * The suggested titles per group type.
 *
 * @return array<string, list<string>>
 */
function searchSuggestedTitles(TestResponse $response): array
{
    return collect($response->json('groups'))->mapWithKeys(fn (array $group): array => [$group['type'] => array_column($group['items'], 'title')])->all();
}

test('suggests nothing for fewer than two characters', function (string $query) {
    searchItem($this->movies, MediaItemType::Movie, 'A');

    $response = $this->actingAs($this->viewer)->getJson(route('search.suggest', ['q' => $query]));

    $response->assertOk()->assertExactJson(['query' => trim($query), 'groups' => []]);
})->with(['empty' => [''], 'one character' => ['a'], 'one character with spaces' => ['  a  ']]);

test('ranks exact titles, then titles starting with the text, then the rest, each by title', function () {
    searchItem($this->movies, MediaItemType::Movie, 'A Harbor Tale');
    searchItem($this->movies, MediaItemType::Movie, 'Harbormaster');
    searchItem($this->movies, MediaItemType::Movie, 'Harbor Lights', ['title_sort' => 'Harbor Lights']);
    searchItem($this->movies, MediaItemType::Movie, 'HARBOR');
    searchItem($this->movies, MediaItemType::Movie, 'Arbor Day');

    $response = $this->actingAs($this->viewer)->getJson(route('search.suggest', ['q' => ' harbor ']));

    $response->assertJsonPath('query', 'harbor');
    expect(searchSuggestedTitles($response))->toBe(['movie' => ['HARBOR', 'Harbor Lights', 'Harbormaster', 'A Harbor Tale']]);
});

test('suggests a few items of each kind in a fixed order, with each kind\'s total and results link', function () {
    foreach (range(1, 7) as $number) {
        searchItem($this->movies, MediaItemType::Movie, "Harbor {$number}");
        searchItem($this->music, MediaItemType::Track, "Song {$number}", ['original_title' => 'Harbor Choir', 'grandparent_title' => 'Various Artists', 'parent_title' => 'Hits']);
    }

    foreach (range(1, 4) as $number) {
        searchItem($this->shows, MediaItemType::Episode, "Harbor Night {$number}", ['grandparent_title' => 'Docks', 'parent_index' => 1, 'index' => $number]);
    }

    searchItem($this->music, MediaItemType::Artist, 'Harbor Band');
    searchItem($this->music, MediaItemType::Track, 'Other Song', ['grandparent_title' => 'Harbor Band']);
    searchItem($this->shows, MediaItemType::Season, 'Harbor Season');

    $response = $this->actingAs($this->viewer)->getJson(route('search.suggest', ['q' => 'harbor']));

    expect(array_column($response->json('groups'), 'type'))->toBe(['movie', 'episode', 'artist', 'track'])
        ->and(array_column($response->json('groups'), 'total'))->toBe([7, 4, 1, 7])
        ->and(searchSuggestedTitles($response))->toBe([
            'movie' => ['Harbor 1', 'Harbor 2', 'Harbor 3', 'Harbor 4', 'Harbor 5'],
            'episode' => ['Harbor Night 1', 'Harbor Night 2', 'Harbor Night 3'],
            'artist' => ['Harbor Band'],
            'track' => ['Song 1', 'Song 2', 'Song 3'],
        ]);
    $response->assertJsonPath('groups.0.label', 'Movies')
        ->assertJsonPath('groups.0.href', '/search?q=harbor&tab=movies')
        ->assertJsonPath('groups.3.href', '/search?q=harbor&tab=tracks')
        ->assertJsonPath('groups.3.items.0.subtitle', 'Harbor Choir · Hits')
        ->assertJsonPath('groups.1.items.0.shape', 'wide');
});

test('matches percent signs and underscores literally', function () {
    searchItem($this->movies, MediaItemType::Movie, '100% Harbor');
    searchItem($this->movies, MediaItemType::Movie, '100 Harbors');
    searchItem($this->movies, MediaItemType::Movie, 'snake_case');
    searchItem($this->movies, MediaItemType::Movie, 'snakeXcase');

    $percent = $this->actingAs($this->viewer)->getJson(route('search.suggest', ['q' => '0%']));
    $underscore = $this->actingAs($this->viewer)->getJson(route('search.suggest', ['q' => 'e_c']));

    expect(searchSuggestedTitles($percent))->toBe(['movie' => ['100% Harbor']])
        ->and(searchSuggestedTitles($underscore))->toBe(['movie' => ['snake_case']]);
});

test('suggests only items in libraries the viewer may see', function (?string $viewer, array $titles) {
    app(Settings::class)->setGuestBrowsing(true);
    searchItem($this->movies, MediaItemType::Movie, 'Harbor Open');
    $members = Library::factory()->for($this->server)->create(['minimum_role' => MinimumRole::User]);
    searchItem($members, MediaItemType::Movie, 'Harbor Members');
    $admins = Library::factory()->for($this->server)->create(['minimum_role' => MinimumRole::Admin]);
    searchItem($admins, MediaItemType::Movie, 'Harbor Admins');
    $notSynced = Library::factory()->for($this->server)->create(['sync_enabled' => false]);
    searchItem($notSynced, MediaItemType::Movie, 'Harbor Hidden');

    if ($viewer !== null) {
        $this->actingAs($viewer === 'admin' ? User::factory()->admin()->create() : $this->viewer);
    }

    $response = $this->getJson(route('search.suggest', ['q' => 'harbor']));

    expect(searchSuggestedTitles($response))->toBe(['movie' => $titles]);
})->with([
    'guest' => [null, ['Harbor Open']],
    'user' => ['user', ['Harbor Members', 'Harbor Open']],
    'admin' => ['admin', ['Harbor Admins', 'Harbor Members', 'Harbor Open']],
]);

test('sends guests to the login page when guest browsing is off', function () {
    $this->get(route('search', ['q' => 'harbor']))->assertRedirect(route('login'));
    $this->get(route('search.suggest', ['q' => 'harbor']))->assertRedirect(route('login'));
});

test('shows all results on the tab of the first kind with matches, with counts on every tab', function () {
    searchItem($this->shows, MediaItemType::Show, 'Harbor Watch', ['year' => 2001]);
    searchItem($this->shows, MediaItemType::Episode, 'Harbor Night', ['grandparent_title' => 'Docks']);
    searchItem($this->shows, MediaItemType::Episode, 'Harbor Day', ['grandparent_title' => 'Docks']);
    searchItem($this->shows, MediaItemType::Show, 'Quiet Valley');

    $response = $this->actingAs($this->viewer)->get(route('search', ['q' => 'harbor']));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('search/index')
        ->where('q', 'harbor')
        ->where('library', null)
        ->where('views', null)
        ->where('tab', ['slug' => 'shows', 'type' => 'show', 'label' => 'Shows'])
        ->where('tabs', [
            ['slug' => 'movies', 'label' => 'Movies', 'href' => '/search?q=harbor&tab=movies', 'active' => false, 'count' => 0],
            ['slug' => 'shows', 'label' => 'Shows', 'href' => '/search?q=harbor&tab=shows', 'active' => true, 'count' => 1],
            ['slug' => 'episodes', 'label' => 'Episodes', 'href' => '/search?q=harbor&tab=episodes', 'active' => false, 'count' => 2],
            ['slug' => 'artists', 'label' => 'Artists', 'href' => '/search?q=harbor&tab=artists', 'active' => false, 'count' => 0],
            ['slug' => 'albums', 'label' => 'Albums', 'href' => '/search?q=harbor&tab=albums', 'active' => false, 'count' => 0],
            ['slug' => 'tracks', 'label' => 'Tracks', 'href' => '/search?q=harbor&tab=tracks', 'active' => false, 'count' => 0],
        ])
        ->where('total', 1)
        ->where('tabTotal', 1)
        ->where('items.data.0.title', 'Harbor Watch')
        ->where('filters.0', ['key' => 'library', 'label' => 'Library', 'kind' => 'options', 'selected' => [], 'searchable' => false])
        ->where('filters.1', ['key' => 'server', 'label' => 'Server', 'kind' => 'options', 'selected' => [], 'searchable' => false])
        ->where('resetHref', '/search?q=harbor&tab=shows'));
});

test('narrows results by library and server on top of the text', function () {
    $den = MediaServer::factory()->create(['name' => 'Den']);
    $denMovies = Library::factory()->for($den)->create(['title' => 'Movies']);
    searchItem($this->movies, MediaItemType::Movie, 'Harbor Attic');
    searchItem($denMovies, MediaItemType::Movie, 'Harbor Den');
    searchItem($denMovies, MediaItemType::Movie, 'Quiet Den');

    $all = $this->actingAs($this->viewer)->get(route('search', ['q' => 'harbor', 'tab' => 'movies']));
    $byLibrary = $this->actingAs($this->viewer)->get('/search?q=harbor&tab=movies&library[]='.$denMovies->id);
    $byServer = $this->actingAs($this->viewer)->get('/search?q=harbor&tab=movies&server[]='.$this->server->id);

    $all->assertInertia(fn (Assert $page) => $page
        ->where('total', 2)
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('facets.library.options', [
                ['value' => (string) $this->movies->id, 'label' => 'Movies (Attic)', 'count' => 1],
                ['value' => (string) $denMovies->id, 'label' => 'Movies (Den)', 'count' => 1],
            ])
            ->where('facets.server.options', [
                ['value' => (string) $this->server->id, 'label' => 'Attic', 'count' => 1],
                ['value' => (string) $den->id, 'label' => 'Den', 'count' => 1],
            ])));
    $byLibrary->assertInertia(fn (Assert $page) => $page->where('items.data.0.title', 'Harbor Den')->where('total', 1)->where('tabTotal', 2)->where('query', 'library[]='.$denMovies->id));
    $byServer->assertInertia(fn (Assert $page) => $page->where('items.data.0.title', 'Harbor Attic')->where('total', 1));
});

test('applies the text on top of the other filters', function () {
    $drama = searchItem($this->movies, MediaItemType::Movie, 'Harbor Drama');
    MediaItemTag::query()->create(['media_item_id' => $drama->id, 'kind' => 'genre', 'value' => 'Drama']);
    searchItem($this->movies, MediaItemType::Movie, 'Harbor Comedy');
    $other = searchItem($this->movies, MediaItemType::Movie, 'Quiet Drama');
    MediaItemTag::query()->create(['media_item_id' => $other->id, 'kind' => 'genre', 'value' => 'Drama']);

    $response = $this->actingAs($this->viewer)->get('/search?q=harbor&tab=movies&genre[]=Drama');

    expect(array_column($response->inertiaProps('items.data'), 'title'))->toBe(['Harbor Drama']);
});

test('narrows results by a person and studio, with the person filters after the scope filters', function () {
    $amber = searchItem($this->movies, MediaItemType::Movie, 'Harbor Amber', ['studio' => 'Northwind Films']);
    MediaItemPerson::query()->create(['media_item_id' => $amber->id, 'kind' => 'actor', 'name' => 'Soren Ashcombe']);
    $birch = searchItem($this->movies, MediaItemType::Movie, 'Harbor Birch', ['studio' => 'Glasshouse Media']);
    MediaItemPerson::query()->create(['media_item_id' => $birch->id, 'kind' => 'actor', 'name' => 'Soren Ashcombe']);
    $quiet = searchItem($this->movies, MediaItemType::Movie, 'Quiet Amber', ['studio' => 'Northwind Films']);
    MediaItemPerson::query()->create(['media_item_id' => $quiet->id, 'kind' => 'actor', 'name' => 'Soren Ashcombe']);

    $response = $this->actingAs($this->viewer)->get('/search?q=harbor&tab=movies&actor[]=Soren%20Ashcombe&studio[]=Northwind%20Films');

    $response->assertInertia(fn (Assert $page) => $page
        ->where('items.data.0.title', 'Harbor Amber')
        ->where('total', 1)
        ->where('filters.4', ['key' => 'actor', 'label' => 'Actor', 'kind' => 'people', 'selected' => ['Soren Ashcombe']])
        ->where('query', 'actor[]=Soren%20Ashcombe&studio[]=Northwind%20Films'));
});

test('shows no results without a search text', function () {
    searchItem($this->movies, MediaItemType::Movie, 'Harbor');

    $response = $this->actingAs($this->viewer)->get(route('search'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('q', '')
        ->where('tab.slug', 'movies')
        ->where('total', 0)
        ->where('tabTotal', 0)
        ->where('items.data', [])
        ->where('tabs.0.count', 0));
});
