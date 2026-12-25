<?php

use App\Enums\SyncKind;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Jobs\RunSyncStep;
use App\Models\Library;
use App\Models\SyncRun;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00'));
});

test('starts a full sync of a library that was never synced', function () {
    Queue::fake([RunSyncStep::class]);
    $library = Library::factory()->create(['last_synced_at' => null]);

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    $run = $library->syncRuns()->sole();
    expect($run)
        ->kind->toBe(SyncKind::Full)
        ->trigger->toBe(SyncTrigger::Schedule)
        ->status->toBe(SyncStatus::Queued);
    Queue::assertPushed(RunSyncStep::class, fn (RunSyncStep $job): bool => $job->syncRunId === $run->id);
});

test('starts an incremental sync once the interval has passed', function (string $lastSyncedAt, ?SyncKind $expected) {
    Queue::fake([RunSyncStep::class]);
    app(Settings::class)->setSyncIntervalMinutes(15);
    $library = Library::factory()->create(['last_synced_at' => $lastSyncedAt, 'last_full_synced_at' => '2026-12-25 03:05:00']);

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    expect($library->syncRuns()->first()?->kind)->toBe($expected);
})->with([
    'last synced 15 minutes ago' => ['2026-12-25 11:45:00', SyncKind::Incremental],
    'last synced 10 minutes ago' => ['2026-12-25 11:50:00', null],
]);

test('starts the nightly full sync once its time has passed in the install time zone', function (string $timezone, string $now, string $lastFullSyncedAt, ?SyncKind $expected) {
    Queue::fake([RunSyncStep::class]);
    $this->travelTo(CarbonImmutable::parse($now));
    $settings = app(Settings::class);
    $settings->setTimezone($timezone);
    $settings->setFullSyncTime('03:00');
    $library = Library::factory()->create([
        'last_synced_at' => CarbonImmutable::parse($now)->subMinutes(5),
        'last_full_synced_at' => $lastFullSyncedAt,
    ]);

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    expect($library->syncRuns()->first()?->kind)->toBe($expected);
})->with([
    'Copenhagen, 03:30 local' => ['Europe/Copenhagen', '2026-12-25 02:30:00', '2026-12-24 02:10:00', SyncKind::Full],
    'Copenhagen, 02:30 local' => ['Europe/Copenhagen', '2026-12-25 01:30:00', '2026-12-24 02:10:00', null],
    'Copenhagen, already done today' => ['Europe/Copenhagen', '2026-12-25 02:30:00', '2026-12-25 02:10:00', null],
    'New York, 02:30 local' => ['America/New_York', '2026-12-25 07:30:00', '2026-12-24 08:10:00', null],
    'New York, 03:30 local' => ['America/New_York', '2026-12-25 08:30:00', '2026-12-24 08:10:00', SyncKind::Full],
]);

test('skips libraries with sync off or a sync in progress', function () {
    Queue::fake([RunSyncStep::class]);
    Library::factory()->create(['sync_enabled' => false, 'last_synced_at' => null]);
    $busy = Library::factory()->create(['last_synced_at' => '2026-12-24 12:00:00']);
    SyncRun::factory()->for($busy)->running()->create();

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    expect(SyncRun::query()->count())->toBe(1);
    Queue::assertNothingPushed();
});

test('waits one interval before trying again after a failed sync', function () {
    Queue::fake([RunSyncStep::class]);
    app(Settings::class)->setSyncIntervalMinutes(15);
    $library = Library::factory()->create(['last_synced_at' => null]);
    SyncRun::factory()->for($library)->failed()->create(['finished_at' => '2026-12-25 11:50:00']);

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();
    expect($library->syncRuns()->count())->toBe(1);

    $this->travel(5)->minutes();
    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    expect($library->syncRuns()->count())->toBe(2)
        ->and($library->syncRuns()->latest('id')->first()?->status)->toBe(SyncStatus::Queued);
});

test('marks runs that stopped making progress as failed', function () {
    Queue::fake([RunSyncStep::class]);
    $stalled = SyncRun::factory()->running()->create(['updated_at' => '2026-12-25 11:44:00']);
    $busy = SyncRun::factory()->running()->create(['updated_at' => '2026-12-25 11:50:00']);

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    expect($stalled->fresh())
        ->status->toBe(SyncStatus::Failed)
        ->error->toBe('The sync stopped responding.');
    expect($busy->fresh()?->status)->toBe(SyncStatus::Running)
        ->and(SyncRun::query()->count())->toBe(2);
});

test('queues the current step again of runs that stopped moving, at most once per two minutes', function () {
    Queue::fake([RunSyncStep::class]);
    $stranded = SyncRun::factory()->running()->create([
        'cursor' => ['type' => 'movie', 'offset' => 500, 'step' => 3],
        'updated_at' => '2026-12-25 11:57:00',
    ]);
    SyncRun::factory()->running()->create(['updated_at' => '2026-12-25 11:59:00']);

    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();
    $this->travel(1)->minute();
    $this->artisan('omniscient:sync-scheduled')->assertSuccessful();

    Queue::assertPushed(RunSyncStep::class, 1);
    Queue::assertPushed(RunSyncStep::class, fn (RunSyncStep $job): bool => $job->syncRunId === $stranded->id && $job->step === 3);
    expect($stranded->fresh()?->status)->toBe(SyncStatus::Running);
});
