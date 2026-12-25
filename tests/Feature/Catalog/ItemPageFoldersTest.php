<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaPart;
use App\Models\MediaVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

/**
 * An item of the given type under a parent (and grandparent) in the parent's library.
 */
function itemFoldersItem(MediaItemType $type, ?MediaItem $parent = null, ?MediaItem $grandparent = null, ?Library $library = null): MediaItem
{
    return MediaItem::factory()->for($library ?? $parent?->library ?? Library::factory()->create())->ofType($type)->create([
        'parent_rating_key' => $parent?->rating_key,
        'grandparent_rating_key' => $grandparent?->rating_key,
    ]);
}

/**
 * An episode or track with one version made of the given files (path => size in bytes).
 *
 * @param  array<string, int|null>  $files
 */
function itemFoldersFiles(MediaItemType $type, MediaItem $parent, MediaItem $grandparent, array $files): MediaItem
{
    $item = itemFoldersItem($type, $parent, $grandparent);
    $version = MediaVersion::query()->create(['media_item_id' => $item->id]);

    foreach ($files as $path => $size) {
        MediaPart::query()->create(['media_version_id' => $version->id, 'media_item_id' => $item->id, 'file' => $path, 'size' => $size]);
    }

    return $item;
}

/**
 * A show with one season in a TV library.
 *
 * @return array{0: MediaItem, 1: MediaItem}
 */
function itemFoldersShow(): array
{
    $show = itemFoldersItem(MediaItemType::Show, library: Library::factory()->ofType(LibraryType::Show)->create());

    return [$show, itemFoldersItem(MediaItemType::Season, $show)];
}

/**
 * An artist with one album in a music library.
 *
 * @return array{0: MediaItem, 1: MediaItem}
 */
function itemFoldersArtist(): array
{
    $artist = itemFoldersItem(MediaItemType::Artist, library: Library::factory()->ofType(LibraryType::Music)->create());

    return [$artist, itemFoldersItem(MediaItemType::Album, $artist)];
}

test('lists the folders of a season\'s files with their file counts and total sizes, by path', function () {
    [$show, $season] = itemFoldersShow();
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['/tv/Quiet Orchard/Season 02/E01.mkv' => 1_000_000_000]);
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['/tv/Quiet Orchard/Season 02/E02.mkv' => 2_000_000_000]);
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['/archive/Quiet Orchard/Season 02/E03 Part 1.mkv' => null, '/archive/Quiet Orchard/Season 02/E03 Part 2.mkv' => null]);
    itemFoldersFiles(MediaItemType::Episode, itemFoldersItem(MediaItemType::Season, $show), $show, ['/tv/Quiet Orchard/Season 01/E01.mkv' => 1_000_000_000]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $season));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', [
        ['path' => '/archive/Quiet Orchard/Season 02', 'fileCount' => 2, 'size' => null],
        ['path' => '/tv/Quiet Orchard/Season 02', 'fileCount' => 2, 'size' => '3.0 GB'],
    ]));
});

test('lists a show split across two roots with its season folders folded into each show folder', function () {
    [$show, $season] = itemFoldersShow();
    foreach (['/tv/Quiet Orchard/Season 1/a.mkv', '/tv/Quiet Orchard/Specials/b.mkv', '/tv/Quiet Orchard/c.mkv', '/archive/Quiet Orchard/Series 2/d.mkv', '/archive/Quiet Orchard/Extras/e.mkv'] as $path) {
        itemFoldersFiles(MediaItemType::Episode, $season, $show, [$path => 1_000_000_000]);
    }

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $show));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', [
        ['path' => '/archive/Quiet Orchard', 'fileCount' => 1, 'size' => '1.0 GB'],
        ['path' => '/archive/Quiet Orchard/Extras', 'fileCount' => 1, 'size' => '1.0 GB'],
        ['path' => '/tv/Quiet Orchard', 'fileCount' => 3, 'size' => '3.0 GB'],
    ]));
});

test('folds season folders into the show folder whatever their spelling', function (string $folder) {
    [$show, $season] = itemFoldersShow();
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ["/tv/Quiet Orchard/{$folder}/E01.mkv" => 1_000]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $show));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders.0.path', '/tv/Quiet Orchard'));
})->with(['Season 1', 'Season 01', 'series 2', 'SPECIALS', 'S01']);

test('lists an album\'s folder with its disc folders folded into it', function (string $disc) {
    [$artist, $album] = itemFoldersArtist();
    itemFoldersFiles(MediaItemType::Track, $album, $artist, ["/music/The Placeholder Band/Imaginary Tunes/{$disc}/01.flac" => 30_000_000]);
    itemFoldersFiles(MediaItemType::Track, $album, $artist, ['/music/The Placeholder Band/Imaginary Tunes/02.flac' => 20_000_000]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $album));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', [
        ['path' => '/music/The Placeholder Band/Imaginary Tunes', 'fileCount' => 2, 'size' => '50 MB'],
    ]));
})->with(['CD1', 'CD 1', 'disc 2', 'Disk 2']);

test('lists an artist\'s folders as the parents of its album folders', function () {
    [$artist, $album] = itemFoldersArtist();
    $later = itemFoldersItem(MediaItemType::Album, $artist);
    itemFoldersFiles(MediaItemType::Track, $album, $artist, ['/music/The Placeholder Band/Imaginary Tunes/CD1/01.flac' => 10_000_000]);
    itemFoldersFiles(MediaItemType::Track, $album, $artist, ['/music/The Placeholder Band/Imaginary Tunes/CD2/01.flac' => 10_000_000]);
    itemFoldersFiles(MediaItemType::Track, $later, $artist, ['/music/The Placeholder Band/Later Album/01.flac' => 10_000_000]);
    itemFoldersFiles(MediaItemType::Track, $later, $artist, ['/archive/The Placeholder Band/Later Album/02.flac' => 10_000_000]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $artist));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', [
        ['path' => '/archive/The Placeholder Band', 'fileCount' => 1, 'size' => '10 MB'],
        ['path' => '/music/The Placeholder Band', 'fileCount' => 3, 'size' => '30 MB'],
    ]));
});

test('keeps the backslashes of Windows paths', function () {
    [$show, $season] = itemFoldersShow();
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['D:\TV\Quiet Orchard\Season 01\E01.mkv' => 1_000_000_000]);
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['\\\\nas\tv\Quiet Orchard\Season 02\E01.mkv' => 1_000_000_000]);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $show));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', [
        ['path' => 'D:\TV\Quiet Orchard', 'fileCount' => 1, 'size' => '1.0 GB'],
        ['path' => '\\\\nas\tv\Quiet Orchard', 'fileCount' => 1, 'size' => '1.0 GB'],
    ]));
});

test('counts only the files of the show\'s own episodes in its own library', function () {
    [$show, $season] = itemFoldersShow();
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['/tv/Quiet Orchard/Season 1/E01.mkv' => 1_000]);
    $otherLibrary = Library::factory()->ofType(LibraryType::Show)->create();
    $sameKeys = ['parent_rating_key' => $season->rating_key, 'grandparent_rating_key' => $show->rating_key];
    $stranger = MediaItem::factory()->for($otherLibrary)->ofType(MediaItemType::Episode)->create($sameKeys);
    $strangerVersion = MediaVersion::query()->create(['media_item_id' => $stranger->id]);
    MediaPart::query()->create(['media_version_id' => $strangerVersion->id, 'media_item_id' => $stranger->id, 'file' => '/other/Stranger Show/Season 1/E01.mkv']);

    $response = $this->actingAs(User::factory()->admin()->create())->get(route('items.show', $show));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', [
        ['path' => '/tv/Quiet Orchard', 'fileCount' => 1, 'size' => '1 KB'],
    ]));
});

test('sends no folders to viewers who may not see files', function () {
    [$show, $season] = itemFoldersShow();
    itemFoldersFiles(MediaItemType::Episode, $season, $show, ['/tv/Quiet Orchard/Season 1/E01.mkv' => 1_000]);

    $response = $this->actingAs(User::factory()->create())->get(route('items.show', $show));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('folders', null));
});
