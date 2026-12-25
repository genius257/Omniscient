<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Version
    |--------------------------------------------------------------------------
    |
    | The running Omniscient version. Docker images set APP_VERSION at build
    | time; local development reports "dev".
    |
    */

    'version' => env('APP_VERSION', 'dev'),

    /*
    |--------------------------------------------------------------------------
    | Repository
    |--------------------------------------------------------------------------
    |
    | Where the source lives and where bugs in Omniscient itself are reported.
    |
    */

    'repository_url' => 'https://github.com/genius257/Omniscient',

    /*
    |--------------------------------------------------------------------------
    | Default Time Zone
    |--------------------------------------------------------------------------
    |
    | Suggested during first-run setup. Unraid and linuxserver.io based images
    | pass the host's time zone as TZ. Dates are always stored in UTC.
    |
    */

    'default_timezone' => env('TZ', 'UTC'),

    /*
    |--------------------------------------------------------------------------
    | Sync
    |--------------------------------------------------------------------------
    |
    | Items per library listing page and per media-details request. Lower them
    | if a slow server times out during a sync; the schedule is set in Admin.
    |
    */

    'sync' => [
        'page_size' => (int) env('OMNISCIENT_SYNC_PAGE_SIZE', 500),
        'details_batch_size' => (int) env('OMNISCIENT_SYNC_DETAILS_BATCH_SIZE', 50),
    ],

];
