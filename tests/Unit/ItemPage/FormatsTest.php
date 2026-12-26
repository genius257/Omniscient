<?php

use App\Services\ItemPage\Formats;

test('names sample rates in kilohertz without trailing zeros', function (?int $hertz, ?string $expected) {
    expect(Formats::sampleRate($hertz))->toBe($expected);
})->with([
    '96 kHz' => [96_000, '96 kHz'],
    '44.1 kHz' => [44_100, '44.1 kHz'],
    '22.05 kHz' => [22_050, '22.05 kHz'],
    'unknown' => [null, null],
    'zero' => [0, null],
]);

test('shortens bit depth and sample rate to "24/96" only when both are known', function (?int $bits, ?int $hertz, ?string $expected) {
    expect(Formats::audioResolution($bits, $hertz))->toBe($expected);
})->with([
    'hi-res' => [24, 96_000, '24/96'],
    'CD' => [16, 44_100, '16/44.1'],
    'lossy, no bit depth' => [null, 44_100, null],
    'no sample rate' => [24, null, null],
]);

test('names a channel layout as the server does, else the channel count', function (?string $layout, ?int $channels, ?string $expected) {
    expect(Formats::channelLayout($layout, $channels))->toBe($expected);
})->with([
    'stereo' => ['stereo', 2, 'Stereo'],
    'side surround' => ['5.1(side)', 6, '5.1 (side)'],
    'no layout' => [null, 1, 'Mono'],
    'blank layout' => [' ', 6, '5.1'],
    'nothing known' => [null, null, null],
]);

test('names loudness and its range, or whichever is known', function (?float $lufs, ?float $range, array $expected) {
    expect(Formats::loudness($lufs, $range))->toBe($expected);
})->with([
    'both' => [-9.21, 6.14, ['-9.2 LUFS', 'range 6.1 LU']],
    'loudness only' => [-14.0, null, ['-14.0 LUFS']],
    'range only' => [null, 3.0, ['Range 3.0 LU']],
    'neither' => [null, null, []],
]);

test('names track and album gains with a sign above zero, or whichever is known', function (?float $track, ?float $album, array $expected) {
    expect(Formats::replayGain($track, $album))->toBe($expected);
})->with([
    'both' => [-4.79, 1.2, ['track -4.8 dB', 'album +1.2 dB']],
    'rounds to zero' => [0.04, null, ['track 0.0 dB']],
    'album only' => [null, -5.1, ['album -5.1 dB']],
    'neither' => [null, null, []],
]);
