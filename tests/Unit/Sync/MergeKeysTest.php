<?php

use App\Contracts\ServerItem;
use App\Enums\MediaItemType;
use App\Services\Sync\MergeKeys;

test('items keyed by their own IDs prefer tmdb, then imdb, tvdb, mbid, then the plex GUID', function (array $externalIds, ?string $guid, ?string $expected) {
    $item = new ServerItem(key: '1', type: MediaItemType::Movie, title: 'Synthetic', guid: $guid, externalIds: $externalIds);

    expect(MergeKeys::for($item))->toBe($expected);
})->with([
    'tmdb first' => [['imdb' => 'tt0000001', 'tvdb' => '3', 'tmdb' => '2'], 'plex://movie/5f00000000000000000000aa', 'movie:tmdb:2'],
    'imdb before tvdb' => [['tvdb' => '3', 'imdb' => 'tt0000001'], null, 'movie:imdb:tt0000001'],
    'plex GUID without IDs' => [[], 'plex://movie/5F00000000000000000000AA', 'movie:plex:5f00000000000000000000aa'],
    'unmatched' => [[], 'local://1', null],
    'no GUID at all' => [[], null, null],
]);

test('seasons, episodes and tracks build on their parent key and position', function (MediaItemType $type, ?int $index, ?int $parentIndex, ?string $expected) {
    $item = new ServerItem(key: '1', type: $type, title: 'Synthetic', index: $index, parentIndex: $parentIndex);

    expect(MergeKeys::for($item, 'parent:tmdb:1'))->toBe($expected);
})->with([
    'season' => [MediaItemType::Season, 0, null, 'parent:tmdb:1:s0'],
    'episode' => [MediaItemType::Episode, 2, 1, 'parent:tmdb:1:s1e2'],
    'episode without season number' => [MediaItemType::Episode, 2, null, null],
    'track on disc 2' => [MediaItemType::Track, 3, 2, 'parent:tmdb:1:d2t3'],
    'track without disc number' => [MediaItemType::Track, 3, null, 'parent:tmdb:1:d1t3'],
    'track without number' => [MediaItemType::Track, null, 1, null],
]);

test('children of items without a key get none', function () {
    $episode = new ServerItem(key: '1', type: MediaItemType::Episode, title: 'Synthetic', index: 1, parentIndex: 1);

    expect(MergeKeys::for($episode))->toBeNull();
});

test('keys longer than the column are dropped instead of cut', function () {
    $season = new ServerItem(key: '1', type: MediaItemType::Season, title: 'Synthetic', index: 1);

    expect(MergeKeys::for($season, str_repeat('x', 118)))->toBeNull()
        ->and(MergeKeys::for($season, str_repeat('x', 117)))->toBe(str_repeat('x', 117).':s1');
});
