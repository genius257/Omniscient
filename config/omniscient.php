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

];
