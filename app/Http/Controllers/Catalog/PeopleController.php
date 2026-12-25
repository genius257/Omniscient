<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\MediaItemType;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Services\Catalog\CatalogScope;
use App\Services\Catalog\CatalogState;
use App\Services\Catalog\FilterRegistry;
use App\Services\Catalog\PeopleSuggestions;
use App\Support\Settings;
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
     * viewer may see (the search page). `filters` is the page's own query string: its filters (and on the
     * search page its search text) narrow the counted items, and the people already picked are left out.
     */
    public function suggest(Request $request, Settings $settings, PeopleSuggestions $people): JsonResponse
    {
        $type = is_string($request->query('type')) ? MediaItemType::tryFrom($request->query('type')) : null;
        $kinds = $type === null ? [] : FilterRegistry::peopleKinds($type);

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(self::TYPES)],
            // When the type has no person filters, the kind is checked against every kind, so only the type is reported.
            'kind' => ['required', 'string', Rule::in($kinds === [] ? FilterRegistry::peopleKinds(MediaItemType::Movie) : $kinds)],
            'q' => ['present', 'nullable', 'string', 'max:100'],
            'library' => ['nullable', 'integer', 'min:1'],
            'filters' => ['nullable', 'string', 'max:8000'],
        ]);

        $viewer = $request->user();
        $library = null;

        if (isset($validated['library'])) {
            $library = Library::query()->find($request->integer('library'));
            abort_unless($library !== null && $library->isVisibleTo($viewer), 404);
        }

        $text = trim((string) ($validated['q'] ?? ''));

        if (mb_strlen($text) < PeopleSuggestions::MIN_LENGTH) {
            return response()->json(['people' => []]);
        }

        $type = MediaItemType::from($validated['type']);
        parse_str($validated['filters'] ?? '', $pageQuery);
        $timezone = $settings->timezone();

        if ($library !== null) {
            $scope = new CatalogScope([$library->id], $type);
            $state = CatalogState::fromInput($type, FilterRegistry::for($type, $timezone), $pageQuery);
        } else {
            $libraries = Library::query()->visibleTo($viewer)->with('mediaServer')->get()
                ->filter(fn (Library $library): bool => in_array($type, MediaItemType::tabsFor($library->type), true))
                ->values();
            $search = is_string($pageQuery['q'] ?? null) ? trim($pageQuery['q']) : '';
            $scope = new CatalogScope(array_values($libraries->map(fn (Library $library): int => $library->id)->all()), $type, $search === '' ? null : $search);
            $state = CatalogState::fromInput($type, FilterRegistry::for($type, $timezone, $libraries), $pageQuery);
        }

        $items = $scope->query()->toBase();
        $state->applyTo($items);
        $picked = $state->values[$validated['kind']] ?? [];

        return response()->json([
            'people' => $people->find($items, $validated['kind'], $text, is_array($picked) ? array_values($picked) : []),
        ]);
    }
}
