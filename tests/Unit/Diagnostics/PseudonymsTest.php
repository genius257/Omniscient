<?php

use App\Services\Diagnostics\Pseudonyms;

test('paths keep their depth, extension, year, episode and season shape', function (string $path, bool $isFile, string $pattern) {
    expect((new Pseudonyms)->path($path, $isFile))->toMatch($pattern);
})->with([
    'movie file' => ['/media/movies/Made Up (1999)/Made Up (1999) - 1080p.mkv', true, '#^/Title 1/Title 2/Title 3 \(1999\)/Title 4 \(1999\)\.mkv$#'],
    'episode file' => ['/tv/Some Show (2010)/Season 02/Some Show - s02e03-e04 - Title.mp4', true, '#^/Title 1/Title 2 \(2010\)/Season 02/Title 3 - S02E03-E04\.mp4$#'],
    'folder with a dot' => ['/music/Mr. Example', false, '#^/Title 1/Title 2$#'],
    'windows path' => ['D:\\Movies\\Made Up (1999)\\movie.avi', true, '#^D:\\\\Title 1\\\\Title 2 \(1999\)\\\\Title 3\.avi$#'],
    'specials' => ['/tv/Show/Specials/Show - S00E01.mkv', true, '#^/Title 1/Title 2/Specials/Title 2 - S00E01\.mkv$#'],
]);

test('the same name gets the same placeholder in every path', function () {
    $pseudonyms = new Pseudonyms;

    $folder = $pseudonyms->path('/movies/Made Up (1999)', false);
    $file = $pseudonyms->path('/movies/Made Up (1999)/Made Up (1999).mkv', true);

    expect($file)->toBe("{$folder}/".basename($folder).'.mkv');
});

test('IDs keep their shape and stay unique', function () {
    $pseudonyms = new Pseudonyms;

    expect($pseudonyms->id('tt0133093'))->toBe('tt0000001')
        ->and($pseudonyms->id('5d776825880197001ec967c5'))->toBe('000000000000000000000002')
        ->and($pseudonyms->id('c0ffee00-0000-4000-8000-00000000beef'))->toBe('00000000-0000-0000-0000-000000000003')
        ->and($pseudonyms->id('7'))->toBe('4')
        ->and($pseudonyms->id('8'))->toBe('5')
        ->and($pseudonyms->id('tt0133093'))->toBe('tt0000001');
});

test('IDs longer than their original never collide', function () {
    $pseudonyms = new Pseudonyms;

    $ids = array_map(fn (int $id): string => $pseudonyms->id((string) $id), range(1, 120));

    expect(array_unique($ids))->toHaveCount(120);
});

test('external IDs keep the provider and the plex item kind', function () {
    $pseudonyms = new Pseudonyms;

    expect($pseudonyms->guid('plex://movie/5d776825880197001ec967c5'))->toBe('plex://movie/000000000000000000000001')
        ->and($pseudonyms->guid('imdb://tt0133093'))->toBe('imdb://tt0000002')
        ->and($pseudonyms->guid('com.plexapp.agents.imdb://tt0133093?lang=en'))->toBe('com.plexapp.agents.imdb://tt0000002?lang=en')
        ->and($pseudonyms->guid('com.plexapp.agents.thetvdb://81189/2/5?lang=en'))->toBe('com.plexapp.agents.thetvdb://00003/2/5?lang=en');
});
