<?php

use App\Services\Plex\PlexServer;

test('base URLs keep only scheme, host, port and path', function (string $url, string $expected) {
    expect(PlexServer::normalizeBaseUrl($url))->toBe($expected);
})->with([
    'trailing slash' => ['http://plex-attic.test:32400/', 'http://plex-attic.test:32400'],
    'path' => ['HTTPS://plex-attic.test/plex/', 'https://plex-attic.test/plex'],
    'query string' => ['http://plex-attic.test:32400/?X-Plex-Token=abc', 'http://plex-attic.test:32400'],
    'fragment and user info' => ['http://someone:secret@plex-attic.test:32400/#x', 'http://plex-attic.test:32400'],
    'ipv6' => ['http://[fd00::10]:32400', 'http://[fd00::10]:32400'],
]);
