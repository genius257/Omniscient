<?php

namespace App\Http\Controllers;

use App\Enums\MinimumRole;
use App\Models\MediaItem;
use App\Services\Artwork\ArtworkCache;
use App\Services\Artwork\ArtworkKind;
use App\Support\Settings;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves an item's poster or background from Omniscient's own artwork cache, so no server address or token
 * reaches the browser (SPEC Q14). Items the viewer may not see are a 404, never a 403, so nothing about
 * hidden libraries leaks.
 */
class ArtworkController extends Controller
{
    /** How long browsers may reuse an image without asking again, in seconds. */
    private const int MAX_AGE = 86400;

    public function __invoke(Request $request, MediaItem $mediaItem, ArtworkKind $kind, ArtworkCache $artwork, Settings $settings): Response
    {
        $library = $mediaItem->library;

        abort_unless($library->sync_enabled && $library->minimum_role->allows($request->user()), 404);

        $image = $artwork->image($mediaItem, $kind, $kind->width($request->integer('width'))) ?? abort(404);

        $response = response($image->contents, 200, ['Content-Type' => $image->contentType])
            ->setMaxAge(self::MAX_AGE)
            ->setEtag($image->name);

        // Shared caches may only keep images anyone can see; everything else is for this viewer's browser only.
        $library->minimum_role === MinimumRole::Guest && $settings->guestBrowsing()
            ? $response->setPublic()
            : $response->setPrivate();

        $response->isNotModified($request);

        return $response;
    }
}
