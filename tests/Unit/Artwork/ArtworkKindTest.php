<?php

use App\Services\Artwork\ArtworkKind;

test('requested widths snap up to the next cache width', function (int $requested, int $expected) {
    expect(ArtworkKind::Thumb->width($requested))->toBe($expected)
        ->and(ArtworkKind::Art->width($requested))->toBe($expected);
})->with([
    'below the smallest' => [1, 160],
    'exact step' => [320, 320],
    'just above a step' => [321, 640],
    'between steps' => [1000, 1280],
    'largest step' => [1920, 1920],
    'above the largest' => [5000, 1920],
]);

test('posters default to 320 and backgrounds to 1280 when no width is requested', function (int $requested) {
    expect(ArtworkKind::Thumb->width($requested))->toBe(320)
        ->and(ArtworkKind::Art->width($requested))->toBe(1280);
})->with(['none' => 0, 'negative' => -40]);

test('posters are 2:3 and backgrounds 16:9', function (int $width, int $posterHeight, int $backgroundHeight) {
    expect(ArtworkKind::Thumb->height($width))->toBe($posterHeight)
        ->and(ArtworkKind::Art->height($width))->toBe($backgroundHeight);
})->with([
    [160, 240, 90],
    [320, 480, 180],
    [640, 960, 360],
    [1280, 1920, 720],
    [1920, 2880, 1080],
]);
