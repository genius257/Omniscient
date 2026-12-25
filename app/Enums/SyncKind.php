<?php

namespace App\Enums;

/**
 * Full: list everything and remove what is gone. Incremental: only items Plex changed since the last sync.
 */
enum SyncKind: string
{
    case Full = 'full';
    case Incremental = 'incremental';
}
