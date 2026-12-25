<?php

namespace App\Services\Plex;

use RuntimeException;

/**
 * A plex.tv call failed. The message can be shown to an admin.
 */
class PlexTvException extends RuntimeException {}
