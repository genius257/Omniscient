<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Laravel Boost overrides
|--------------------------------------------------------------------------
|
| Only the options Omniscient changes. Boost merges its own defaults from
| vendor/laravel/boost/config/boost.php for everything else.
|
| - Project rules are off: decisions live in the local working notes.
| - Laravel Cloud guidance is excluded: Omniscient ships as a Docker image.
|
*/

return [

    'rules' => [
        'enabled' => env('BOOST_RULES_ENABLED', false),
        'scoped_guidelines' => env('BOOST_RULES_SCOPED_GUIDELINES', false),
    ],

    'guidelines' => [
        'exclude' => ['deployments'],
    ],

    'skills' => [
        'exclude' => ['deploying-to-cloud'],
    ],

];
