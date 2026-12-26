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

test('maps every kind of tag in the server\'s order, trimmed and once each, leaving out kinds without values', function () {
    $item = PlexItemMapper::item([
        'ratingKey' => '3111',
        'type' => 'album',
        'Genre' => [['tag' => 'Rock'], ['tag' => ' Indie '], ['tag' => 'Rock']],
        'Collection' => [['tag' => 'Favourites']],
        'Style' => [['tag' => 'Shoegaze'], ['tag' => 'Dream Pop']],
        'Mood' => [['tag' => 'Wistful'], ['tag' => '']],
        'Format' => [['tag' => 'EP']],
        'Subformat' => [['tag' => 'Live'], ['tag' => 'Remix']],
        'Country' => [['tag' => 'Sweden']],
        'Label' => [['tag' => 'Not a tag kind']],
    ]);

    expect($item?->tags)->toBe([
        'genre' => ['Rock', 'Indie'],
        'collection' => ['Favourites'],
        'style' => ['Shoegaze', 'Dream Pop'],
        'mood' => ['Wistful'],
        'format' => ['EP'],
        'subformat' => ['Live', 'Remix'],
        'country' => ['Sweden'],
    ]);
    expect(PlexItemMapper::item(['ratingKey' => '3112', 'type' => 'album', 'Mood' => [['tag' => ' ']]])?->tags)->toBe([]);
});

test('reads the rating count and the audio details of a stream from numbers and from strings', function (array $values) {
    $track = PlexItemMapper::item([
        'ratingKey' => '3121',
        'type' => 'track',
        'ratingCount' => $values[0],
        'Media' => [['id' => 1, 'Part' => [['id' => 2, 'Stream' => [[
            'streamType' => 2,
            'codec' => 'flac',
            'samplingRate' => $values[1],
            'bitDepth' => $values[2],
            'audioChannelLayout' => ' 5.1(side) ',
            'loudness' => $values[3],
            'lra' => $values[4],
            'gain' => $values[5],
            'albumGain' => $values[6],
            'peak' => $values[7],
            'albumPeak' => $values[8],
        ]]]]]],
    ]);

    expect($track?->ratingCount)->toBe(12480);
    expect($track?->versions[0]->streams[0])
        ->samplingRate->toBe(96000)
        ->bitDepth->toBe(24)
        ->audioChannelLayout->toBe('5.1(side)')
        ->loudness->toBe(-9.21)
        ->loudnessRange->toBe(6.1)
        ->gain->toBe(-4.79)
        ->albumGain->toBe(5.0)
        ->peak->toBe(0.988007)
        ->albumPeak->toBe(1.012);
})->with([
    'numbers' => [[12480, 96000, 24, -9.21, 6.1, -4.79, 5, 0.988007, 1.012]],
    'strings' => [['12480', '96000', '24', '-9.21', '6.1', '-4.79', '5', '0.988007', '1.012']],
]);

test('leaves out audio details that are missing or not numbers, and reads none from video streams', function () {
    $item = PlexItemMapper::item([
        'ratingKey' => '3122',
        'type' => 'track',
        'ratingCount' => 'many',
        'Media' => [['id' => 1, 'Part' => [['id' => 2, 'Stream' => [
            ['streamType' => 2, 'codec' => 'mp3', 'loudness' => 'loud', 'lra' => '', 'gain' => null, 'peak' => '1e999', 'audioChannelLayout' => ' '],
            ['streamType' => 1, 'codec' => 'hevc', 'bitDepth' => 10, 'samplingRate' => 48000, 'loudness' => -9],
        ]]]]],
    ]);

    expect($item?->ratingCount)->toBeNull();
    expect($item?->versions[0]->streams)->toHaveCount(2)->each(fn ($stream) => $stream
        ->samplingRate->toBeNull()
        ->bitDepth->toBeNull()
        ->audioChannelLayout->toBeNull()
        ->loudness->toBeNull()
        ->loudnessRange->toBeNull()
        ->gain->toBeNull()
        ->albumGain->toBeNull()
        ->peak->toBeNull()
        ->albumPeak->toBeNull());
});
