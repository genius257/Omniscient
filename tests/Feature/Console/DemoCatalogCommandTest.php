<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaItemTag;
use App\Models\MediaPart;
use App\Models\MediaServer;
use App\Models\MediaStream;
use App\Models\MediaVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
});

test('fills two demo servers with movies, shows and music', function () {
    $this->artisan('omniscient:demo-catalog', ['--movies' => 20, '--shows' => 2, '--artists' => 3])
        ->expectsOutputToContain('Demo catalog ready')
        ->assertSuccessful();

    $servers = MediaServer::query()->orderBy('name')->get();
    expect($servers->pluck('name')->all())->toBe(['Attic Server', 'Demo Server'])
        ->and($servers->pluck('base_url')->unique()->all())->toBe(['http://demo.invalid']);

    $libraries = Library::query()->get();
    expect($libraries)->toHaveCount(6)
        ->and($libraries->every(fn (Library $library): bool => $library->sync_enabled && $library->last_synced_at !== null && $library->item_counts !== null))->toBeTrue()
        ->and($libraries->countBy(fn (Library $library): string => $library->type->value)->all())->toBe(['movie' => 2, 'show' => 2, 'music' => 2]);

    $movies = MediaItem::query()->where('type', MediaItemType::Movie)->get();
    expect($movies->count())->toBeGreaterThanOrEqual(20)
        ->and($movies->whereNotNull('thumb'))->toHaveCount(0)
        ->and(MediaItem::query()->where('type', MediaItemType::Show)->count())->toBe(2)
        ->and(MediaItem::query()->where('type', MediaItemType::Episode)->count())->toBeGreaterThanOrEqual(6)
        ->and(MediaItem::query()->where('type', MediaItemType::Artist)->where('title', '!=', 'Various Artists')->count())->toBe(3)
        ->and(MediaItem::query()->where('type', MediaItemType::Track)->count())->toBeGreaterThanOrEqual(8)
        ->and(MediaVersion::query()->count())->toBeGreaterThan(0)
        ->and(MediaStream::query()->where('stream_type', 3)->count())->toBeGreaterThan(0)
        ->and(MediaStream::query()->where('bitrate', '<', 0)->count())->toBe(0);

    $musicLibrary = $libraries->firstWhere('type', LibraryType::Music);
    expect($musicLibrary->item_counts['track'])->toBe(MediaItem::query()->where('library_id', $musicLibrary->id)->where('type', MediaItemType::Track)->count());
});

test('gives music release types, styles, moods, countries, listeners and audio details', function () {
    $this->artisan('omniscient:demo-catalog', ['--movies' => 0, '--shows' => 0, '--artists' => 12])->assertSuccessful();

    $kindsOf = fn (MediaItemType $type, string $kind): int => MediaItemTag::query()
        ->where('kind', $kind)
        ->whereIn('media_item_id', MediaItem::query()->where('type', $type)->select('id'))
        ->distinct()
        ->count('media_item_id');
    $albums = MediaItem::query()->where('type', MediaItemType::Album)->count();
    $trackStreams = MediaStream::query()->where('stream_type', 2)->get();
    expect($kindsOf(MediaItemType::Album, 'format'))->toBe($albums)
        ->and($kindsOf(MediaItemType::Album, 'style'))->toBe($albums)
        ->and($kindsOf(MediaItemType::Album, 'mood'))->toBe($albums)
        ->and($kindsOf(MediaItemType::Artist, 'style'))->toBe(MediaItem::query()->where('type', MediaItemType::Artist)->where('title', '!=', 'Various Artists')->count())
        ->and($kindsOf(MediaItemType::Artist, 'country'))->toBeGreaterThan(0)
        ->and($kindsOf(MediaItemType::Track, 'mood'))->toBeGreaterThan(0)
        ->and(MediaItem::query()->where('type', MediaItemType::Track)->whereNotNull('rating_count')->exists())->toBeTrue();
    expect($trackStreams)->toHaveCount(MediaItem::query()->where('type', MediaItemType::Track)->count())
        ->and($trackStreams->whereNull('sampling_rate'))->toHaveCount(0)
        ->and($trackStreams->whereIn('codec', ['mp3', 'aac'])->whereNotNull('bit_depth'))->toHaveCount(0)
        ->and($trackStreams->where('codec', 'flac')->pluck('bit_depth')->unique()->sort()->values()->all())->toBe([16, 24])
        ->and($trackStreams->whereNotNull('loudness')->count())->toBeGreaterThan(intdiv($trackStreams->count(), 2));
});

test('adds up the file sizes of every item as a sync does', function () {
    $this->artisan('omniscient:demo-catalog', ['--movies' => 5, '--shows' => 2, '--artists' => 2])->assertSuccessful();

    $show = MediaItem::query()->where('type', MediaItemType::Show)->firstOrFail();
    $artist = MediaItem::query()->where('type', MediaItemType::Artist)->where('title', '!=', 'Various Artists')->firstOrFail();
    $filesOf = fn (MediaItem $parent, MediaItemType $type): int => (int) MediaPart::query()
        ->whereIn('media_item_id', MediaItem::query()->where('library_id', $parent->library_id)->where('type', $type)->where('grandparent_rating_key', $parent->rating_key)->select('id'))
        ->sum('size');

    expect(MediaItem::query()->whereIn('type', [MediaItemType::Movie, MediaItemType::Episode, MediaItemType::Track])->whereNull('total_size')->exists())->toBeFalse()
        ->and($show->total_size)->toBe($filesOf($show, MediaItemType::Episode))
        ->and($artist->total_size)->toBe($filesOf($artist, MediaItemType::Track));
});

test('refuses to add a second demo catalog unless asked to replace it', function () {
    $this->artisan('omniscient:demo-catalog', ['--movies' => 5, '--shows' => 1, '--artists' => 1])->assertSuccessful();
    $realServer = MediaServer::factory()->create();

    $this->artisan('omniscient:demo-catalog', ['--movies' => 5, '--shows' => 1, '--artists' => 1])
        ->expectsOutputToContain('A demo catalog exists already. Use --fresh to replace it.')
        ->assertFailed();
    $items = MediaItem::query()->count();

    $this->artisan('omniscient:demo-catalog', ['--movies' => 5, '--shows' => 1, '--artists' => 1, '--fresh' => true])->assertSuccessful();

    expect(MediaServer::query()->count())->toBe(3)
        ->and(MediaItem::query()->count())->toBe($items)
        ->and($realServer->exists())->toBeTrue();
});

test('refuses to run in production unless forced', function () {
    $this->app['env'] = 'production';

    $this->artisan('omniscient:demo-catalog', ['--movies' => 1, '--shows' => 0, '--artists' => 0])
        ->expectsOutputToContain('The demo catalog is for local development. Use --force to add it anyway.')
        ->assertFailed();
    expect(MediaServer::query()->count())->toBe(0);

    $this->artisan('omniscient:demo-catalog', ['--movies' => 1, '--shows' => 0, '--artists' => 0, '--force' => true])->assertSuccessful();
    expect(MediaServer::query()->count())->toBe(2);
});

test('refuses sizes that are not whole numbers', function () {
    $this->artisan('omniscient:demo-catalog', ['--movies' => 'many'])
        ->expectsOutputToContain('--movies must be a whole number.')
        ->assertFailed();
});
