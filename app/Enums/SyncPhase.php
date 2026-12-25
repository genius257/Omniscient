<?php

namespace App\Enums;

/**
 * Where a sync run is. Listing pages through every item type (parents before children); details reads
 * versions and streams of new or changed movies and episodes; sweep (full runs only) removes items the
 * server no longer has; finish records the sync on the library.
 */
enum SyncPhase: string
{
    case Listing = 'list';
    case Details = 'details';
    case Sweep = 'sweep';
    case Finish = 'finish';
}
