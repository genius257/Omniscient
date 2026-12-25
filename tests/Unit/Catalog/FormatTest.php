<?php

use App\Services\Catalog\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

test('names channel layouts', function (?int $channels, ?string $label) {
    expect(Format::channels($channels))->toBe($label);
})->with([
    'none' => [null, null],
    'mono' => [1, 'Mono'],
    'stereo' => [2, 'Stereo'],
    '5.1' => [6, '5.1'],
    '7.1' => [8, '7.1'],
    'other' => [3, '3 channels'],
]);

test('shows durations in hours and minutes, and track lengths as a clock', function () {
    expect(Format::duration(2_520_000))->toBe('42 min')
        ->and(Format::duration(7_440_000))->toBe('2 h 4 min')
        ->and(Format::duration(7_200_000))->toBe('2 h')
        ->and(Format::duration(null))->toBeNull()
        ->and(Format::clock(225_000))->toBe('3:45')
        ->and(Format::clock(3_725_000))->toBe('1:02:05');
});

test('shows sizes in binary gigabytes, below one gigabyte in megabytes', function () {
    expect(Format::size(1024 ** 3))->toBe('1.0 GB')
        ->and(Format::size((int) (58.94 * 1024 ** 3)))->toBe('58.9 GB')
        ->and(Format::size(734 * 1024 ** 2))->toBe('734 MB')
        ->and(Format::size(null))->toBeNull();
});

test('names codecs the way people know them, and unknown ones in capitals', function () {
    expect(Format::codec('hevc'))->toBe('HEVC')
        ->and(Format::codec('h264'))->toBe('H.264')
        ->and(Format::codec('eac3'))->toBe('E-AC3')
        ->and(Format::codec('dca'))->toBe('DTS')
        ->and(Format::codec('xvid'))->toBe('XVID')
        ->and(Format::audio('truehd', 8))->toBe('TrueHD 7.1')
        ->and(Format::audio(null, 2))->toBe('Stereo')
        ->and(Format::format('flac', 1411))->toBe('FLAC · 1,411 kb/s');
});

test('shows a date in the given time zone without changing it', function () {
    $date = CarbonImmutable::parse('2024-05-11 22:30:00', 'UTC');
    $mutable = Carbon::parse('2024-05-11 22:30:00', 'UTC');

    expect(Format::date($date, 'Europe/Copenhagen'))->toBe('2024-05-12')
        ->and(Format::date($mutable, 'Europe/Copenhagen'))->toBe('2024-05-12')
        ->and($mutable->getTimezone()->getName())->toBe('UTC')
        ->and(Format::date($date))->toBe('2024-05-11');
});
