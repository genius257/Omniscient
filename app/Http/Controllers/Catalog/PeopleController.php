<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\MediaItemType;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Services\Catalog\FilterRegistry;
use App\Services\Catalog\PeopleSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Finds people (actors, directors, writers) for the person filters in the filter panel.
 */
class PeopleController extends Controller
{
    /**
     * The tab types with person filters.
     */
    private const array TYPES = ['movie', 'show', 'episode'];

    /**
     * Up to eight people whose name contains the typed text, with how many items of the tab's type they are in:
     * in one library when `library` is given (it must be visible to the viewer), else in every library the
     * viewer may see (the search page).
     */
    public function suggest(Request $request, PeopleSuggestions $people): JsonResponse
    {
        $type = is_string($request->query('type')) ? MediaItemType::tryFrom($request->query('type')) : null;
        $kinds = $type === null ? [] : FilterRegistry::peopleKinds($type);

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(self::TYPES)],
            // When the type has no person filters, the kind is checked against every kind, so only the type is reported.
            'kind' => ['required', 'string', Rule::in($kinds === [] ? FilterRegistry::peopleKinds(MediaItemType::Movie) : $kinds)],
            'q' => ['present', 'nullable', 'string', 'max:100'],
            'library' => ['nullable', 'integer', 'min:1'],
        ]);

        $viewer = $request->user();
        $libraryIds = null;

        if (isset($validated['library'])) {
            $library = Library::query()->find($request->integer('library'));
            abort_unless($library !== null && $library->isVisibleTo($viewer), 404);
            $libraryIds = [$library->id];
        }

        $text = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($text) < PeopleSuggestions::MIN_LENGTH) {
            return response()->json(['people' => []]);
        }

        $libraryIds ??= array_values(Library::query()->visibleTo($viewer)->pluck('id')->map(intval(...))->all());

        return response()->json([
            'people' => $people->find($libraryIds, MediaItemType::from($validated['type']), $validated['kind'], $text),
        ]);
    }
}
