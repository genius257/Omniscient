<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Enums\MinimumRole;
use App\Models\Library;
use App\Models\SavedView;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->viewer = User::factory()->create();
    $this->library = Library::factory()->ofType(LibraryType::Show)->create();
});

test('saves a named view of a library tab with its canonical query', function () {
    $response = $this->actingAs($this->viewer)
        ->from(route('libraries.show', [$this->library, 'episodes']))
        ->post(route('saved-views.store', [$this->library, 'episodes']), [
            'name' => 'Recent mysteries',
            'query' => '?page=4&sort=added&order=desc&genre[]=Mystery&bogus=1',
        ]);

    $response->assertRedirect(route('libraries.show', [$this->library, 'episodes']))->assertInertiaFlash('status', 'view-saved');
    $view = $this->viewer->savedViews()->sole();
    expect($view->only(['library_id', 'item_type', 'name', 'query']))->toBe([
        'library_id' => $this->library->id,
        'item_type' => MediaItemType::Episode,
        'name' => 'Recent mysteries',
        'query' => 'genre[]=Mystery&sort=added&order=desc',
    ]);
});

test('keeps the picked people in a saved view and drops filters the tab does not have', function () {
    $this->actingAs($this->viewer)->post(route('saved-views.store', [$this->library, 'episodes']), [
        'name' => 'Ezra episodes',
        'query' => 'writer[]=Fenna%20Holloway&studio[]=Harborline&actor[]=Soren%20Ashcombe&actor[]=Liesl%20Carraway&director[]=Ezra%20Starling',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->viewer)->post(route('saved-views.store', [$this->library, 'shows']), [
        'name' => 'Soren shows',
        'query' => 'director[]=Ezra%20Starling&actor[]=Soren%20Ashcombe',
    ])->assertSessionHasNoErrors();

    expect($this->viewer->savedViews()->orderBy('id')->pluck('query')->all())->toBe([
        'actor[]=Liesl%20Carraway&actor[]=Soren%20Ashcombe&director[]=Ezra%20Starling&writer[]=Fenna%20Holloway',
        'actor[]=Soren%20Ashcombe',
    ]);
});

test('saves a view without a query as all items', function () {
    $this->actingAs($this->viewer)->post(route('saved-views.store', [$this->library, 'shows']), ['name' => 'Everything']);

    expect($this->viewer->savedViews()->sole()->query)->toBe('');
});

test('refuses a name the viewer already uses on the same tab', function () {
    SavedView::factory()->for($this->viewer)->for($this->library)->create(['item_type' => MediaItemType::Show, 'name' => 'Favourites']);

    $response = $this->actingAs($this->viewer)->post(route('saved-views.store', [$this->library, 'shows']), ['name' => 'Favourites']);

    $response->assertSessionHasErrors(['name' => 'You already have a view with this name.']);
    expect(SavedView::query()->count())->toBe(1);
});

test('allows the same name on another tab or for another user', function () {
    SavedView::factory()->for($this->viewer)->for($this->library)->create(['item_type' => MediaItemType::Show, 'name' => 'Favourites']);
    SavedView::factory()->for($this->library)->create(['item_type' => MediaItemType::Episode, 'name' => 'Favourites']);

    $this->actingAs($this->viewer)->post(route('saved-views.store', [$this->library, 'episodes']), ['name' => 'Favourites'])->assertSessionHasNoErrors();

    expect($this->viewer->savedViews()->count())->toBe(2);
});

test('validates the name and query', function (array $data, string $field) {
    $response = $this->actingAs($this->viewer)->post(route('saved-views.store', [$this->library, 'shows']), $data);

    $response->assertSessionHasErrors($field);
    expect(SavedView::query()->count())->toBe(0);
})->with([
    'missing name' => [['query' => ''], 'name'],
    'long name' => [['name' => str_repeat('a', 101)], 'name'],
    'long query' => [['name' => 'Long', 'query' => str_repeat('a', 4001)], 'query'],
]);

test('answers 404 when saving a view of a library the viewer may not see or a tab it does not have', function (array $library, string $tab) {
    $hidden = Library::factory()->ofType(LibraryType::Show)->create($library);

    $this->actingAs($this->viewer)->post(route('saved-views.store', [$hidden, $tab]), ['name' => 'Mine'])->assertNotFound();

    expect(SavedView::query()->count())->toBe(0);
})->with([
    'library for admins' => [['minimum_role' => MinimumRole::Admin], 'shows'],
    'sync off' => [['sync_enabled' => false], 'shows'],
    'tab of another library type' => [[], 'tracks'],
]);

test('renames a view and replaces its query', function () {
    $view = SavedView::factory()->for($this->viewer)->for($this->library)->create(['item_type' => MediaItemType::Show, 'name' => 'Old', 'query' => 'sort=year']);

    $this->actingAs($this->viewer)->put(route('saved-views.update', $view), ['name' => 'New'])->assertInertiaFlash('status', 'view-updated');
    expect($view->refresh()->only(['name', 'query']))->toBe(['name' => 'New', 'query' => 'sort=year']);

    $this->actingAs($this->viewer)->put(route('saved-views.update', $view), ['query' => 'mode=table&year_min=1990']);
    expect($view->refresh()->only(['name', 'query']))->toBe(['name' => 'New', 'query' => 'year_min=1990&mode=table']);
});

test('refuses renaming a view to the name of another of the viewer\'s views', function () {
    SavedView::factory()->for($this->viewer)->for($this->library)->create(['item_type' => MediaItemType::Show, 'name' => 'Taken']);
    $view = SavedView::factory()->for($this->viewer)->for($this->library)->create(['item_type' => MediaItemType::Show, 'name' => 'Mine']);

    $this->actingAs($this->viewer)->put(route('saved-views.update', $view), ['name' => 'Taken'])->assertSessionHasErrors(['name' => 'You already have a view with this name.']);
    $this->actingAs($this->viewer)->put(route('saved-views.update', $view), ['name' => 'Mine'])->assertSessionHasNoErrors();
});

test('deletes a view', function () {
    $view = SavedView::factory()->for($this->viewer)->for($this->library)->create(['item_type' => MediaItemType::Show]);

    $this->actingAs($this->viewer)->delete(route('saved-views.destroy', $view))->assertInertiaFlash('status', 'view-deleted');

    $this->assertModelMissing($view);
});

test('answers 404 when another user changes or deletes a view', function () {
    $view = SavedView::factory()->for($this->library)->create(['item_type' => MediaItemType::Show, 'name' => 'Theirs']);

    $this->actingAs($this->viewer)->put(route('saved-views.update', $view), ['name' => 'Mine'])->assertNotFound();
    $this->actingAs($this->viewer)->delete(route('saved-views.destroy', $view))->assertNotFound();

    expect($view->refresh()->name)->toBe('Theirs');
});

test('sends guests to the login page', function () {
    app(Settings::class)->setGuestBrowsing(true);
    $view = SavedView::factory()->for($this->library)->create(['item_type' => MediaItemType::Show]);

    $this->post(route('saved-views.store', [$this->library, 'shows']), ['name' => 'Mine'])->assertRedirect(route('login'));
    $this->put(route('saved-views.update', $view), ['name' => 'Mine'])->assertRedirect(route('login'));
    $this->delete(route('saved-views.destroy', $view))->assertRedirect(route('login'));

    expect(SavedView::query()->count())->toBe(1);
});
