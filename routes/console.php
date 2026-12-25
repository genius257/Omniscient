<?php

use Illuminate\Support\Facades\Schedule;

// Decides each minute which libraries are due for an incremental or nightly full sync (settings: Admin › Sync).
Schedule::command('omniscient:sync-scheduled')->everyMinute()->withoutOverlapping();
