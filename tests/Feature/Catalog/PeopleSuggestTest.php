<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemPerson;
use App\Models\MediaServer;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->viewer = User::factory()->create();
    $this->server = MediaServer::factory()->create();
    $this->movies = Library::factory()->for($this->server)->create();
});

/**
 * An item with cast and crew.
 *
 * @param  array<string, list<string>>  $people  kind => names
 * @param  array<string, mixed>  $attributes
 */
function peopleSuggestItem(Library $library, MediaItemType $type, array $people, array $attributes = []): MediaItem
{
    $item = MediaItem::factory()->for($library)->ofType($type)->create($attributes);

    foreach ($people as $kind => $names) {
        foreach ($names as $position => $name) {
            MediaItemPerson::query()->create(['media_item_id' => $item->id, 'kind' => $kind, 'name' => $name, 'position' => $position]);
        }
    }

    return $item;
}

/**
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function peopleSuggestQuery(array $query): array
{
    return ['kind' => 'actor', 'type' => 'movie', ...$query];
}

test('finds people of the kind whose name contains the text, ignoring case', function () {
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe', 'Liesl Sorensen', 'Ezra Starling'], 'director' => ['Soren Director']]);

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => ' SOREN '])));

    $response->assertOk()->assertExactJson(['people' => [
        ['name' => 'Liesl Sorensen', 'count' => 1],
        ['name' => 'Soren Ashcombe', 'count' => 1],
    ]]);
});

test('counts distinct items of the tab type', function () {
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe', 'Soren Ashcombe']]);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']]);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['writer' => ['Soren Ashcombe']]);
    $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    peopleSuggestItem($shows, MediaItemType::Episode, ['actor' => ['Soren Ashcombe']]);
    peopleSuggestItem($shows, MediaItemType::Show, ['actor' => ['Soren Ashcombe']]);

    $movies = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'soren'])));
    $episodes = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'soren', 'type' => 'episode'])));

    $movies->assertExactJson(['people' => [['name' => 'Soren Ashcombe', 'count' => 2]]]);
    $episodes->assertExactJson(['people' => [['name' => 'Soren Ashcombe', 'count' => 1]]]);
});

test('lists at most eight people, most items first, then by name', function () {
    foreach (['Ann Vale' => 1, 'Bo Vale' => 3, 'Cy Vale' => 1, 'Di Vale' => 2, 'Ed Vale' => 1, 'Flo Vale' => 1, 'Gus Vale' => 1, 'Hal Vale' => 1, 'Ida Vale' => 1, 'Jo Vale' => 4] as $name => $movies) {
        for ($movie = 0; $movie < $movies; $movie++) {
            peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => [$name]]);
        }
    }

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'vale'])));

    expect($response->json('people'))->toBe([
        ['name' => 'Jo Vale', 'count' => 4],
        ['name' => 'Bo Vale', 'count' => 3],
        ['name' => 'Di Vale', 'count' => 2],
        ['name' => 'Ann Vale', 'count' => 1],
        ['name' => 'Cy Vale', 'count' => 1],
        ['name' => 'Ed Vale', 'count' => 1],
        ['name' => 'Flo Vale', 'count' => 1],
        ['name' => 'Gus Vale', 'count' => 1],
    ]);
});

test('counts only the items the page lists and leaves out the people already picked', function (string $filters, array $people) {
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe', 'Liesl Sorensen']], ['year' => 2001]);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe', 'Sorcha Vale']], ['year' => 2001]);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Liesl Sorensen', 'Sorcha Vale']], ['year' => 1999]);

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'sor', 'library' => $this->movies->id, 'filters' => $filters])));

    $response->assertOk()->assertExactJson(['people' => $people]);
})->with([
    'no filters' => ['', [['name' => 'Liesl Sorensen', 'count' => 2], ['name' => 'Sorcha Vale', 'count' => 2], ['name' => 'Soren Ashcombe', 'count' => 2]]],
    'another filter' => ['year_min=2000&sort=year&page=3', [['name' => 'Soren Ashcombe', 'count' => 2], ['name' => 'Liesl Sorensen', 'count' => 1], ['name' => 'Sorcha Vale', 'count' => 1]]],
    'a picked actor' => ['actor%5B%5D=Soren%20Ashcombe', [['name' => 'Liesl Sorensen', 'count' => 1], ['name' => 'Sorcha Vale', 'count' => 1]]],
    'two picked actors' => ['actor%5B%5D=Soren%20Ashcombe&actor%5B%5D=Sorcha%20Vale', []],
]);

test('counts on the search page only the items matching its search text and filters', function () {
    $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']], ['title' => 'Harbor Lights', 'year' => 2001]);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']], ['title' => 'Harbor Mist', 'year' => 1999]);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']], ['title' => 'Quiet Field', 'year' => 2001]);
    peopleSuggestItem($shows, MediaItemType::Show, ['actor' => ['Soren Ashcombe']], ['title' => 'Harbor Watch', 'year' => 2001]);

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'soren', 'filters' => 'q=harbor&tab=movies&year_min=2000'])));

    $response->assertOk()->assertExactJson(['people' => [['name' => 'Soren Ashcombe', 'count' => 1]]]);
});

test('finds nobody for fewer than two characters', function (string $text) {
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['A']]);

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => $text])));

    $response->assertOk()->assertExactJson(['people' => []]);
})->with(['empty' => [''], 'one character' => ['a'], 'one character with spaces' => ['  a  ']]);

test('counts people only in libraries the viewer may see, or in the one library asked for', function (?string $viewer, bool $inOneLibrary, int $count) {
    app(Settings::class)->setGuestBrowsing(true);
    peopleSuggestItem($this->movies, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']]);
    $members = Library::factory()->for($this->server)->create(['minimum_role' => MinimumRole::User]);
    peopleSuggestItem($members, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']]);
    $admins = Library::factory()->for($this->server)->create(['minimum_role' => MinimumRole::Admin]);
    peopleSuggestItem($admins, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']]);
    $notSynced = Library::factory()->for($this->server)->create(['sync_enabled' => false]);
    peopleSuggestItem($notSynced, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']]);

    if ($viewer !== null) {
        $this->actingAs($viewer === 'admin' ? User::factory()->admin()->create() : $this->viewer);
    }

    $response = $this->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'soren', ...($inOneLibrary ? ['library' => $this->movies->id] : [])])));

    $response->assertOk()->assertExactJson(['people' => [['name' => 'Soren Ashcombe', 'count' => $count]]]);
})->with([
    'guest' => [null, false, 1],
    'user' => ['user', false, 2],
    'admin' => ['admin', false, 3],
    'admin in one library' => ['admin', true, 1],
]);

test('answers 404 for a library the viewer may not see', function (array $library) {
    $hidden = Library::factory()->for($this->server)->create($library);
    peopleSuggestItem($hidden, MediaItemType::Movie, ['actor' => ['Soren Ashcombe']]);

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'soren', 'library' => $hidden->id])));

    $response->assertNotFound();
})->with([
    'library for admins' => [['minimum_role' => MinimumRole::Admin]],
    'sync off' => [['sync_enabled' => false]],
]);

test('answers 404 for a library that does not exist', function () {
    $this->actingAs($this->viewer)->getJson(route('people.suggest', peopleSuggestQuery(['q' => 'soren', 'library' => 999])))->assertNotFound();
});

test('rejects invalid parameters', function (array $query, string $field) {
    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', $query));

    $response->assertUnprocessable()->assertOnlyJsonValidationErrors([$field]);
})->with([
    'missing kind' => [['type' => 'movie', 'q' => 'soren'], 'kind'],
    'unknown kind' => [['kind' => 'composer', 'type' => 'movie', 'q' => 'soren'], 'kind'],
    'director of shows' => [['kind' => 'director', 'type' => 'show', 'q' => 'soren'], 'kind'],
    'missing type' => [['kind' => 'actor', 'q' => 'soren'], 'type'],
    'type without people' => [['kind' => 'actor', 'type' => 'track', 'q' => 'soren'], 'type'],
    'missing text' => [['kind' => 'actor', 'type' => 'movie'], 'q'],
    'text over 100 characters' => [['kind' => 'actor', 'type' => 'movie', 'q' => str_repeat('a', 101)], 'q'],
    'library not a number' => [['kind' => 'actor', 'type' => 'movie', 'q' => 'soren', 'library' => 'movies'], 'library'],
    'filters not a string' => [['kind' => 'actor', 'type' => 'movie', 'q' => 'soren', 'filters' => ['year_min' => '2000']], 'filters'],
]);

test('accepts actors of shows', function () {
    $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create();
    peopleSuggestItem($shows, MediaItemType::Show, ['actor' => ['Soren Ashcombe']]);

    $response = $this->actingAs($this->viewer)->getJson(route('people.suggest', ['kind' => 'actor', 'type' => 'show', 'q' => 'soren', 'library' => $shows->id]));

    $response->assertOk()->assertExactJson(['people' => [['name' => 'Soren Ashcombe', 'count' => 1]]]);
});

test('sends guests to the login page when guest browsing is off', function () {
    $this->get(route('people.suggest', peopleSuggestQuery(['q' => 'soren'])))->assertRedirect(route('login'));
});
