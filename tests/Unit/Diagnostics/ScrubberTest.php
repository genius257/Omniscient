<?php

use App\Services\Diagnostics\Pseudonyms;
use App\Services\Diagnostics\Scrubber;

function scrubber(array $secrets = [], ?string $serverName = null): Scrubber
{
    return new Scrubber(new Pseudonyms, $secrets, $serverName);
}

test('replaces secrets, IP addresses and plex.direct names inside strings', function (string $value, string $expected) {
    expect(scrubber(['synthetic-token', 'plex-attic.test'], 'Attic Server')->clean($value))->toBe($expected);
})->with([
    'token' => ['header synthetic-token here', 'header <removed> here'],
    'server name in any case' => ['Movies on attic server', 'Movies on <removed>'],
    'host' => ['http://plex-attic.test:32400/library', 'http://<removed>:32400/library'],
    'ipv4' => ['from 10.0.0.12, then 192.168.1.10.', 'from <removed>, then <removed>.'],
    'ipv4 with leading zeros' => ['at 192.168.001.005 now', 'at <removed> now'],
    'version with an octet above 255' => ['1.2.300.4', '1.2.300.4'],
    'ipv6' => ['at fd00::10 and [2001:db8::1]:32400', 'at <removed> and [<removed>]:32400'],
    'plex.direct' => ['https://192-168-1-10.00112233445566778899aabbccddeeff.plex.direct:32400', 'https://<removed>:32400'],
    'query string of a path' => ['/library/metadata/1/thumb/2?X-Plex-Token=abc', '/library/metadata/1/thumb/2'],
    'token in free text' => ['see X-Plex-Token=abc123&x=1', 'see X-Plex-Token=<removed>&x=1'],
    'version kept' => ['1.42.2.10156-f737b826c', '1.42.2.10156-f737b826c'],
    'time kept' => ['starts 12:34:56', 'starts 12:34:56'],
    'legacy guid query kept' => ['com.plexapp.agents.imdb://tt0133093?lang=en', 'com.plexapp.agents.imdb://tt0133093?lang=en'],
    'server name only as a whole word' => ['Attic Servers of Attic Server', 'Attic Servers of <removed>'],
    'macOS account folder' => ['/Users/someone/Movies/a.mkv', '/Users/<removed>/Movies/a.mkv'],
    'Linux account folder' => ['/HOME/someone/media', '/HOME/<removed>/media'],
    'Windows account folder' => ['C:\\Users\\someone\\Videos\\a.mkv', 'C:\\Users\\<removed>\\Videos\\a.mkv'],
]);

test('a generic server name is never replaced inside other strings', function () {
    $scrubber = scrubber(serverName: 'Plex');

    expect($scrubber->clean('plex://movie/abc'))->toBe('plex://movie/abc')
        ->and($scrubber->clean('tv.plex.agents.movie'))->toBe('tv.plex.agents.movie')
        ->and($scrubber->scrub(['friendlyName' => 'Plex', 'agent' => 'tv.plex.agents.movie'], anonymize: false))->toBe(['agent' => 'tv.plex.agents.movie']);
});

test('a specific server name is replaced as a whole word', function () {
    expect(scrubber(serverName: 'Attic')->clean('/mnt/Attic/x'))->toBe('/mnt/<removed>/x');
});

test('short secrets are removed only as a whole value', function () {
    $scrubber = scrubber(['Pi'], 'TV');

    expect($scrubber->clean('Pi'))->toBe('<removed>')
        ->and($scrubber->clean('Pilot'))->toBe('Pilot')
        ->and($scrubber->clean('TV'))->toBe('<removed>')
        ->and($scrubber->clean('TV Shows'))->toBe('TV Shows');
});

test('account folders stay removed in anonymized paths', function () {
    $scrubbed = scrubber()->scrub(['Location' => [['path' => '/home/someone/media/Quiet Orchard']]], anonymize: true);

    expect($scrubbed['Location'][0]['path'])->toMatch('#^/Title \d+/<removed>/Title \d+/Title \d+$#');
});

test('a title, its folder name and a Collection tag share one placeholder', function () {
    $scrubbed = scrubber()->scrub([
        'title' => 'Quiet Orchard',
        'Location' => [['path' => '/tv/Quiet.Orchard (2019)']],
        'Collection' => [['tag' => 'quiet orchard ']],
        'Role' => [['tag' => 'Quiet Orchard']],
    ], anonymize: true);

    expect($scrubbed['Location'][0]['path'])->toBe("/Title 2/{$scrubbed['title']} (2019)")
        ->and($scrubbed['Collection'][0]['tag'])->toBe($scrubbed['title'])
        ->and($scrubbed['Role'][0]['tag'])->toBe('Person 1');
});

test('removes identifying keys and watch state anywhere in the tree and keeps unknown keys', function () {
    $scrubbed = scrubber()->scrub([
        'MediaContainer' => [
            'machineIdentifier' => 'abc',
            'myPlexUsername' => 'someone',
            'futureField' => 'kept',
            'Metadata' => [[
                'ratingKey' => '1',
                'leafCount' => 5,
                'childCount' => 2,
                'userID' => 7,
                'unwatchedLeafCount' => 3,
                'unviewedLeafCount' => 3,
                'owner' => 'someone',
                'viewCount' => 3,
                'accessToken' => 'secret',
                'User' => ['title' => 'someone'],
                'Media' => [['Part' => [['file' => '/media/a.mkv', 'size' => 10]]]],
            ]],
        ],
    ], anonymize: false);

    expect($scrubbed)->toBe([
        'MediaContainer' => [
            'futureField' => 'kept',
            'Metadata' => [[
                'ratingKey' => '1',
                'leafCount' => 5,
                'childCount' => 2,
                'Media' => [['Part' => [['file' => '/media/a.mkv', 'size' => 10]]]],
            ]],
        ],
    ]);
});
