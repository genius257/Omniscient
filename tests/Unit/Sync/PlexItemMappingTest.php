<?php

use App\Services\Plex\PlexItemMapper;

test('external IDs come from Guid entries and from legacy agent GUIDs that name the item itself', function (array $metadata, array $expected) {
    expect(PlexItemMapper::externalIds($metadata))->toBe($expected);
})->with([
    'Guid entries' => [['Guid' => [['id' => 'imdb://tt0000001'], ['id' => 'tmdb://2'], ['id' => 'tvdb://3'], ['id' => 'mbid://00000000-0000-4000-8000-00000000000A']]], ['imdb' => 'tt0000001', 'tmdb' => '2', 'tvdb' => '3', 'mbid' => '00000000-0000-4000-8000-00000000000a']],
    'unknown providers and malformed IDs' => [['Guid' => [['id' => 'anidb://5'], ['id' => 'imdb://nm0000001'], ['id' => 'tmdb://abc'], ['id' => 'mbid://not-a-uuid']]], []],
    'legacy imdb' => [['guid' => 'com.plexapp.agents.imdb://tt0000004?lang=en'], ['imdb' => 'tt0000004']],
    'legacy themoviedb' => [['guid' => 'com.plexapp.agents.themoviedb://603?lang=en'], ['tmdb' => '603']],
    'legacy thetvdb show' => [['guid' => 'com.plexapp.agents.thetvdb://72102?lang=en'], ['tvdb' => '72102']],
    'legacy thetvdb episode names the show' => [['guid' => 'com.plexapp.agents.thetvdb://72102/1/2?lang=en'], []],
    'Guid entries win over the legacy GUID' => [['guid' => 'com.plexapp.agents.imdb://tt0000004', 'Guid' => [['id' => 'imdb://tt0000005']]], ['imdb' => 'tt0000005']],
    'no agent' => [['guid' => 'com.plexapp.agents.none://1234?lang=xn'], []],
    'unmatched' => [['guid' => 'local://1234'], []],
]);

test('HDR comes from the video stream', function (array $stream, ?string $expected) {
    expect(PlexItemMapper::hdr($stream))->toBe($expected);
})->with([
    'Dolby Vision with an HDR10 base layer' => [['DOVIPresent' => '1', 'colorTrc' => 'smpte2084'], 'dolby_vision'],
    'HDR10' => [['colorTrc' => 'smpte2084', 'displayTitle' => '4K HDR10 (HEVC Main 10)'], 'hdr10'],
    'HDR10+' => [['colorTrc' => 'smpte2084', 'displayTitle' => '4K HDR10+ (HEVC Main 10)'], 'hdr10_plus'],
    'HLG' => [['colorTrc' => 'arib-std-b67'], 'hlg'],
    'SDR' => [['colorTrc' => 'bt709', 'DOVIPresent' => false], null],
    'unknown' => [[], null],
]);
