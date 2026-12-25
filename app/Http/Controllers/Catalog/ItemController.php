<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\MediaItem;
use App\Services\ItemPage\ItemPage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Item pages for every item type: a hero with the key facts, then overview, child items, media info and cast
 * and crew. Items in libraries the viewer may not see are a 404, never a 403, so nothing about hidden libraries
 * leaks.
 */
class ItemController extends Controller
{
    public function show(Request $request, MediaItem $mediaItem, ItemPage $page): Response
    {
        abort_unless($mediaItem->library->isVisibleTo($request->user()), 404);

        return Inertia::render('items/show', $page->props($mediaItem, $request->user()));
    }
}
