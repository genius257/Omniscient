<?php

namespace App\Console\Commands;

use App\Enums\SyncKind;
use App\Enums\SyncTrigger;
use App\Models\Library;
use App\Services\Sync\SyncStarter;
use Illuminate\Console\Command;

/**
 * Manual "Sync now" from a shell. In Docker: docker exec -it omniscient artisan omniscient:sync [library] [--full]
 */
class SyncLibraries extends Command
{
    protected $signature = 'omniscient:sync
        {library? : The ID of one library (default: every library with sync on)}
        {--full : List everything and remove what the server no longer has}';

    protected $description = 'Queue a sync of one library or of every library with sync on';

    public function handle(SyncStarter $starter): int
    {
        $query = Library::query()->with('mediaServer')->orderBy('title');
        $id = $this->argument('library');

        if ($id !== null) {
            $library = $query->find($id);

            if ($library === null) {
                $this->components->error(__('No library has the ID :id.', ['id' => $id]));

                return self::FAILURE;
            }

            if (! $library->sync_enabled) {
                $this->components->error(__('Sync is off for :library. Turn it on in Admin › Servers.', ['library' => $library->title]));

                return self::FAILURE;
            }

            $libraries = collect([$library]);
        } else {
            $libraries = $query->where('sync_enabled', true)->get();
        }

        if ($libraries->isEmpty()) {
            $this->components->warn(__('No library has sync turned on.'));

            return self::SUCCESS;
        }

        $kind = $this->option('full') ? SyncKind::Full : SyncKind::Incremental;

        foreach ($libraries as $library) {
            $name = "{$library->title} ({$library->mediaServer->name})";
            $run = $starter->start($library, $kind, SyncTrigger::Manual);

            if ($run === null) {
                $this->components->warn(__(':library: a sync is already running.', ['library' => $name]));
            } else {
                $this->components->info(__($run->kind === SyncKind::Full ? 'Queued a full sync of :library.' : 'Queued an incremental sync of :library.', ['library' => $name]));
            }
        }

        $this->components->info(__('The queue worker runs syncs in the background; Admin › Sync shows their progress.'));

        return self::SUCCESS;
    }
}
