<?php

use App\Enums\SyncKind;
use App\Enums\SyncTrigger;
use App\Jobs\RunSyncStep;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\SyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->server = MediaServer::factory()->create(['name' => 'Attic Server']);
});

test('queues an incremental sync of every library with sync on', function () {
    Queue::fake([RunSyncStep::class]);
    $movies = Library::factory()->for($this->server)->create(['title' => 'Movies', 'last_synced_at' => '2026-12-24 12:00:00']);
    $shows = Library::factory()->for($this->server)->create(['title' => 'Shows', 'last_synced_at' => '2026-12-24 12:00:00']);
    Library::factory()->for($this->server)->create(['sync_enabled' => false]);

    $this->artisan('omniscient:sync')
        ->expectsOutputToContain('Queued an incremental sync of Movies (Attic Server).')
        ->expectsOutputToContain('Queued an incremental sync of Shows (Attic Server).')
        ->assertSuccessful();

    expect(SyncRun::query()->pluck('library_id')->sort()->values()->all())->toBe([$movies->id, $shows->id])
        ->and(SyncRun::query()->pluck('trigger')->unique()->all())->toBe([SyncTrigger::Manual]);
    Queue::assertPushed(RunSyncStep::class, 2);
});

test('queues a full sync of one library', function () {
    Queue::fake([RunSyncStep::class]);
    $movies = Library::factory()->for($this->server)->create(['title' => 'Movies', 'last_synced_at' => '2026-12-24 12:00:00']);
    Library::factory()->for($this->server)->create();

    $this->artisan('omniscient:sync', ['library' => $movies->id, '--full' => true])
        ->expectsOutputToContain('Queued a full sync of Movies (Attic Server).')
        ->assertSuccessful();

    expect(SyncRun::query()->sole())
        ->library_id->toBe($movies->id)
        ->kind->toBe(SyncKind::Full);
});

test('reports a library that is already syncing', function () {
    Queue::fake([RunSyncStep::class]);
    $movies = Library::factory()->for($this->server)->create(['title' => 'Movies']);
    SyncRun::factory()->for($movies)->running()->create();

    $this->artisan('omniscient:sync', ['library' => $movies->id])
        ->expectsOutputToContain('Movies (Attic Server): a sync is already running.')
        ->assertSuccessful();

    expect(SyncRun::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

test('refuses an unknown library or one with sync off', function () {
    Queue::fake([RunSyncStep::class]);
    $off = Library::factory()->for($this->server)->create(['title' => 'Old Movies', 'sync_enabled' => false]);

    $this->artisan('omniscient:sync', ['library' => 999999])
        ->expectsOutputToContain('No library has the ID 999999.')
        ->assertFailed();
    $this->artisan('omniscient:sync', ['library' => $off->id])
        ->expectsOutputToContain('Sync is off for Old Movies.')
        ->assertFailed();

    Queue::assertNothingPushed();
});
