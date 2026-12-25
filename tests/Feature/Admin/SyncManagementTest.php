<?php

use App\Enums\LibraryType;
use App\Enums\MediaItemType;
use App\Enums\SyncKind;
use App\Enums\SyncPhase;
use App\Enums\SyncStatus;
use App\Enums\SyncTrigger;
use App\Jobs\PurgeLibraryIndex;
use App\Jobs\RunSyncStep;
use App\Models\Library;
use App\Models\MediaItem;
use App\Models\MediaServer;
use App\Models\SyncRun;
use App\Models\User;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00:00'));
    $this->admin = User::factory()->admin()->create();
    $this->server = MediaServer::factory()->create(['name' => 'Attic Server', 'access_token' => 'synthetic-sync-tab-token']);
});

describe('index', function () {
    test('shows the schedule and every library with its counts, last sync and latest run, but never tokens', function () {
        $settings = app(Settings::class);
        $settings->setSyncIntervalMinutes(30);
        $settings->setFullSyncTime('04:30');
        $settings->setTimezone('Europe/Copenhagen');
        $shows = Library::factory()->for($this->server)->ofType(LibraryType::Show)->create([
            'title' => 'Test Shows',
            'last_synced_at' => '2026-12-25 11:45:00',
            'last_full_synced_at' => '2026-12-25 03:00:00',
        ]);
        $shows->forceFill(['item_counts' => ['show' => 2, 'episode' => 5]])->save();
        MediaItem::factory()->for($shows)->ofType(MediaItemType::Show)->count(4)->create();
        SyncRun::factory()->for($shows)->create();
        $movies = Library::factory()->for($this->server)->create(['title' => 'Test Movies']);
        $active = SyncRun::factory()->for($movies)->full()->running()->create([
            'cursor' => ['type' => 'movie', 'offset' => 500],
            'progress_current' => 500,
            'progress_total' => 1200,
            'started_at' => '2026-12-25 11:58:00',
        ]);
        $failing = Library::factory()->for($this->server)->create(['title' => 'Failed Movies']);
        SyncRun::factory()->for($failing)->failed('Could not read from Attic Server: Timed out.')->create();
        Library::factory()->for($this->server)->ofType(LibraryType::Music)->create(['title' => 'Test Music', 'sync_enabled' => false]);

        $response = $this->actingAs($this->admin)->get(route('admin.sync.index'));

        $response->assertOk()
            ->assertDontSee('synthetic-sync-tab-token', false)
            ->assertInertia(fn (Assert $page) => $page
                ->component('admin/sync')
                ->where('schedule.intervalMinutes', 30)
                ->where('schedule.fullSyncTime', '04:30')
                ->where('schedule.timezone', 'Europe/Copenhagen')
                ->where('schedule.intervals', [
                    ['value' => 5, 'label' => 'Every 5 minutes'],
                    ['value' => 15, 'label' => 'Every 15 minutes'],
                    ['value' => 30, 'label' => 'Every 30 minutes'],
                    ['value' => 60, 'label' => 'Every hour'],
                    ['value' => 180, 'label' => 'Every 3 hours'],
                    ['value' => 360, 'label' => 'Every 6 hours'],
                    ['value' => 720, 'label' => 'Every 12 hours'],
                    ['value' => 1440, 'label' => 'Once a day'],
                ])
                ->has('libraries', 4)
                ->where('libraries.0.title', 'Failed Movies')
                ->where('libraries.0.activeRun', null)
                ->where('libraries.0.lastError', 'Could not read from Attic Server: Timed out.')
                ->where('libraries.1.title', 'Test Movies')
                ->where('libraries.1.counts', [])
                ->where('libraries.1.activeRun', [
                    'id' => $active->id,
                    'kind' => 'full',
                    'status' => 'running',
                    'phaseLabel' => 'Listing movies',
                    'progressCurrent' => 500,
                    'progressTotal' => 1200,
                    'startedAt' => '2026-12-25T11:58:00+00:00',
                ])
                ->where('libraries.2', [
                    'id' => Library::query()->where('title', 'Test Music')->value('id'),
                    'title' => 'Test Music',
                    'type' => 'music',
                    'typeLabel' => 'Music',
                    'serverName' => 'Attic Server',
                    'syncEnabled' => false,
                    'counts' => [],
                    'lastSyncedAt' => null,
                    'lastFullSyncedAt' => null,
                    'activeRun' => null,
                    'lastError' => null,
                ])
                ->where('libraries.3.title', 'Test Shows')
                ->where('libraries.3.counts', [['label' => 'Shows', 'value' => 2], ['label' => 'Seasons', 'value' => 0], ['label' => 'Episodes', 'value' => 5]])
                ->where('libraries.3.lastSyncedAt', '2026-12-25T11:45:00+00:00')
                ->where('libraries.3.lastFullSyncedAt', '2026-12-25T03:00:00+00:00')
                ->where('libraries.3.lastError', null),
            );
    });

    test('lists the latest 20 runs, newest first, with their results', function () {
        $library = Library::factory()->for($this->server)->create(['title' => 'Test Movies']);
        SyncRun::factory()->for($library)->count(20)->create();
        $latest = SyncRun::factory()->for($library)->full()->create([
            'trigger' => SyncTrigger::Manual,
            'items_added' => 3,
            'items_updated' => 12,
            'items_removed' => 1,
            'started_at' => '2026-12-25 11:00:00',
            'finished_at' => '2026-12-25 11:02:30',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.sync.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->has('runs', 20)
            ->where('runs.0', [
                'id' => $latest->id,
                'libraryTitle' => 'Test Movies',
                'serverName' => 'Attic Server',
                'kind' => 'full',
                'trigger' => 'manual',
                'status' => 'completed',
                'itemsAdded' => 3,
                'itemsUpdated' => 12,
                'itemsRemoved' => 1,
                'error' => null,
                'startedAt' => '2026-12-25T11:00:00+00:00',
                'finishedAt' => '2026-12-25T11:02:30+00:00',
                'durationSeconds' => 150,
            ]),
        );
    });

    test('loads the libraries and runs with the same number of queries however many libraries there are', function () {
        $addLibrary = function (): void {
            $library = Library::factory()->for(MediaServer::factory())->ofType(LibraryType::Show)->create();
            MediaItem::factory()->for($library)->ofType(MediaItemType::Episode)->count(2)->create();
            SyncRun::factory()->for($library)->count(2)->create();
        };
        $queriesForPage = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->get(route('admin.sync.index'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $addLibrary();
        $withOne = $queriesForPage();
        $addLibrary();
        $addLibrary();
        $addLibrary();

        $withFour = $queriesForPage();

        expect($withFour)->toBe($withOne);
    });
});

describe('sync now', function () {
    test('queues a sync of every library with sync on', function () {
        Queue::fake([RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create(['last_synced_at' => '2026-12-25 11:00:00']);
        $shows = Library::factory()->for($this->server)->create(['last_synced_at' => '2026-12-25 11:00:00']);
        Library::factory()->for($this->server)->create(['sync_enabled' => false]);

        $response = $this->actingAs($this->admin)->from(route('admin.sync.index'))->post(route('admin.sync.store'));

        $response->assertRedirectToRoute('admin.sync.index')->assertSessionHas('status', 'sync-started');
        expect(SyncRun::query()->orderBy('library_id')->get()->map(fn (SyncRun $run): array => [$run->library_id, $run->kind, $run->trigger])->all())
            ->toBe([[$movies->id, SyncKind::Incremental, SyncTrigger::Manual], [$shows->id, SyncKind::Incremental, SyncTrigger::Manual]]);
        Queue::assertPushed(RunSyncStep::class, 2);
    });

    test('queues a full sync when asked', function () {
        Queue::fake([RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create(['last_synced_at' => '2026-12-25 11:00:00']);

        $this->actingAs($this->admin)->post(route('admin.sync.store'), ['full' => true]);

        expect($movies->syncRuns()->sole()->kind)->toBe(SyncKind::Full);
    });

    test('queues a sync of one library', function () {
        Queue::fake([RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create(['last_synced_at' => '2026-12-25 11:00:00']);
        Library::factory()->for($this->server)->create();

        $response = $this->actingAs($this->admin)
            ->from(route('admin.sync.index'))
            ->post(route('admin.sync.libraries.store', $movies), ['full' => '1']);

        $response->assertRedirectToRoute('admin.sync.index')->assertSessionHas('status', 'sync-started');
        expect(SyncRun::query()->sole())
            ->library_id->toBe($movies->id)
            ->kind->toBe(SyncKind::Full)
            ->status->toBe(SyncStatus::Queued);
    });

    test('reports a sync that is already running', function () {
        Queue::fake([RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create();
        SyncRun::factory()->for($movies)->queued()->create();

        $this->actingAs($this->admin)->post(route('admin.sync.libraries.store', $movies))
            ->assertSessionHas('status', 'sync-already-running');
        $this->actingAs($this->admin)->post(route('admin.sync.store'))
            ->assertSessionHas('status', 'sync-already-running');

        expect(SyncRun::query()->count())->toBe(1);
        Queue::assertNothingPushed();
    });

    test('refuses a library with sync off', function () {
        Queue::fake([RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create(['title' => 'Old Movies', 'sync_enabled' => false]);

        $response = $this->actingAs($this->admin)->post(route('admin.sync.libraries.store', $movies));

        $response->assertSessionHasErrors(['sync' => 'Sync is off for Old Movies.']);
        Queue::assertNothingPushed();
    });

    test('rejects a full flag that is not a boolean', function () {
        Queue::fake([RunSyncStep::class]);
        Library::factory()->for($this->server)->create();

        $response = $this->actingAs($this->admin)->post(route('admin.sync.store'), ['full' => 'sometimes']);

        $response->assertSessionHasErrors('full');
        Queue::assertNothingPushed();
    });
});

describe('schedule', function () {
    test('saves the interval and the full-sync time', function () {
        $response = $this->actingAs($this->admin)
            ->from(route('admin.sync.index'))
            ->put(route('admin.sync.schedule.update'), ['interval_minutes' => '60', 'full_sync_time' => '04:30']);

        $response->assertRedirectToRoute('admin.sync.index')->assertSessionHas('status', 'schedule-saved');
        $settings = app(Settings::class);
        expect($settings->syncIntervalMinutes())->toBe(60)
            ->and($settings->fullSyncTime())->toBe('04:30');
    });

    test('rejects an interval that is not offered or a malformed time', function (array $input, string $field, string $message) {
        $response = $this->actingAs($this->admin)
            ->put(route('admin.sync.schedule.update'), [...['interval_minutes' => 15, 'full_sync_time' => '03:00'], ...$input]);

        $response->assertSessionHasErrors([$field => $message]);
        expect(app(Settings::class)->get('sync_interval_minutes'))->toBeNull();
    })->with([
        'unknown interval' => [['interval_minutes' => 10], 'interval_minutes', 'Choose one of the listed intervals.'],
        'missing interval' => [['interval_minutes' => ''], 'interval_minutes', 'Choose one of the listed intervals.'],
        'hour out of range' => [['full_sync_time' => '24:00'], 'full_sync_time', 'Enter a time as HH:MM, for example 03:00.'],
        'without leading zero' => [['full_sync_time' => '3:00'], 'full_sync_time', 'Enter a time as HH:MM, for example 03:00.'],
        'with seconds' => [['full_sync_time' => '03:00:00'], 'full_sync_time', 'Enter a time as HH:MM, for example 03:00.'],
    ]);
});

describe('library sync setting', function () {
    test('turning sync off stops its sync and removes its index but keeps the library', function () {
        $movies = Library::factory()->for($this->server)->create(['last_synced_at' => '2026-12-25 11:00:00', 'last_full_synced_at' => '2026-12-25 03:00:00']);
        $movies->forceFill(['item_counts' => ['movie' => 3]])->save();
        MediaItem::factory()->for($movies)->count(3)->create();
        $run = SyncRun::factory()->for($movies)->running()->create();
        $other = MediaItem::factory()->create();

        $response = $this->actingAs($this->admin)
            ->from(route('admin.servers.index'))
            ->patch(route('admin.libraries.update', $movies), ['sync_enabled' => false]);

        $response->assertSessionHas('status', 'library-updated');
        expect($run->fresh())
            ->status->toBe(SyncStatus::Failed)
            ->error->toBe('Sync was turned off for this library.');
        expect($movies->items()->count())->toBe(0);
        $this->assertModelExists($other);
        $movies->refresh();
        expect($movies->sync_enabled)->toBeFalse()
            ->and($movies->last_synced_at)->toBeNull()
            ->and($movies->last_full_synced_at)->toBeNull()
            ->and($movies->item_counts)->toBeNull();
        expect(PurgeLibraryIndex::pending($movies))->toBeFalse()
            ->and($movies->syncRuns()->count())->toBe(1);
    });

    test('turning sync on queues a full sync', function () {
        Queue::fake([RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create(['sync_enabled' => false]);

        $this->actingAs($this->admin)->patch(route('admin.libraries.update', $movies), ['sync_enabled' => true]);

        expect($movies->syncRuns()->sole())
            ->kind->toBe(SyncKind::Full)
            ->trigger->toBe(SyncTrigger::Manual);
        Queue::assertPushed(RunSyncStep::class, 1);
    });

    test('turning sync on while its index is still being purged leaves the full sync to the purge', function () {
        Queue::fake([PurgeLibraryIndex::class, RunSyncStep::class]);
        $movies = Library::factory()->for($this->server)->create(['last_synced_at' => '2026-12-25 11:00:00']);
        MediaItem::factory()->for($movies)->count(3)->create();

        $this->actingAs($this->admin)->patch(route('admin.libraries.update', $movies), ['sync_enabled' => false]);
        $this->actingAs($this->admin)->patch(route('admin.libraries.update', $movies), ['sync_enabled' => true]);

        expect($movies->syncRuns()->exists())->toBeFalse();
        Queue::assertNotPushed(RunSyncStep::class);

        app()->call([new PurgeLibraryIndex($movies->id), 'handle']);
        expect($movies->items()->exists())->toBeFalse()
            ->and($movies->syncRuns()->exists())->toBeFalse();

        app()->call([new PurgeLibraryIndex($movies->id), 'handle']);

        expect($movies->syncRuns()->sole())
            ->kind->toBe(SyncKind::Full)
            ->status->toBe(SyncStatus::Queued);
        Queue::assertPushed(RunSyncStep::class, 1);
        expect(PurgeLibraryIndex::pending($movies))->toBeFalse();
    });

    test('a step of a library whose sync was turned off stops the run', function () {
        $movies = Library::factory()->for($this->server)->create(['sync_enabled' => false]);
        $run = SyncRun::factory()->for($movies)->running()->create(['phase' => SyncPhase::Listing]);

        RunSyncStep::dispatch($run->id, 0);

        expect($run->fresh())
            ->status->toBe(SyncStatus::Failed)
            ->error->toBe('Sync was turned off for this library.');
    });
});

test('the servers page shows when each library and server last synced', function () {
    Library::factory()->for($this->server)->create(['title' => 'A Movies', 'last_synced_at' => '2026-12-25 11:00:00']);
    Library::factory()->for($this->server)->create(['title' => 'B Shows', 'last_synced_at' => '2026-12-25 11:30:00']);
    Library::factory()->for($this->server)->create(['title' => 'C Music', 'last_synced_at' => null]);
    MediaServer::factory()->create(['name' => 'Zebra Server']);

    $response = $this->actingAs($this->admin)->get(route('admin.servers.index'));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('servers.0.lastSyncedAt', '2026-12-25T11:30:00+00:00')
        ->where('servers.0.libraries.0.lastSyncedAt', '2026-12-25T11:00:00+00:00')
        ->where('servers.0.libraries.1.lastSyncedAt', '2026-12-25T11:30:00+00:00')
        ->where('servers.0.libraries.2.lastSyncedAt', null)
        ->where('servers.1.lastSyncedAt', null),
    );
});

test('users who are not admins get 403', function (string $method, string $uri) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->call($method, $uri);

    $response->assertForbidden();
})->with([
    'sync index' => ['GET', fn () => route('admin.sync.index')],
    'sync all' => ['POST', fn () => route('admin.sync.store')],
    'sync one library' => ['POST', fn () => route('admin.sync.libraries.store', Library::factory()->create())],
    'schedule' => ['PUT', fn () => route('admin.sync.schedule.update')],
]);
