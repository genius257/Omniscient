<?php

namespace App\Http\Controllers;

use App\Enums\MinimumRole;
use App\Models\MediaItemPerson;
use App\Services\Artwork\ArtworkCache;
use App\Support\Settings;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a cast or crew member's photo from Omniscient's own artwork cache. The item's server fetches the
 * photo (usually from Plex's metadata servers), so the browser never contacts plex.tv or the server, and no
 * server address or token reaches it (SPEC Q14). People of items the viewer may not see are a 404, never a
 * 403, so nothing about hidden libraries leaks.
 */
class PersonArtworkController extends Controller
{
    /** How long browsers may reuse a photo without asking again, in seconds. */
    private const int MAX_AGE = 86400;

    public function __invoke(Request $request, MediaItemPerson $mediaItemPerson, ArtworkCache $artwork, Settings $settings): Response
    {
        $library = $mediaItemPerson->mediaItem->library;

        abort_unless($library->isVisibleTo($request->user()), 404);

        $image = $artwork->personPhoto($mediaItemPerson) ?? abort(404);

        $response = response($image->contents, 200, ['Content-Type' => $image->contentType])
            ->setMaxAge(self::MAX_AGE)
            ->setEtag($image->name);

        // Shared caches may only keep photos anyone can see; everything else is for this viewer's browser only.
        $library->minimum_role === MinimumRole::Guest && $settings->guestBrowsing()
            ? $response->setPublic()
            : $response->setPrivate();

        $response->isNotModified($request);

        return $response;
    }
}
