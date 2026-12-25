<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\MediaItemType;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Services\Catalog\CatalogPage;
use App\Services\Catalog\CatalogScope;
use App\Services\Catalog\CatalogState;
use App\Services\Catalog\FilterRegistry;
use App\Services\Catalog\SearchSuggestions;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Global search over every library the viewer may see: palette suggestions and the "All results" page with
 * the library filters (SPEC Q33).
 */
class SearchController extends Controller
{
    private const int MAX_LENGTH = 200;

    public function index(Request $request, Settings $settings, SearchSuggestions $search): Response
    {
        $text = self::text($request);
        $libraries = Library::query()->visibleTo($request->user())->with('mediaServer')->orderBy('title')->get();
        $counts = $search->counts(self::ids($libraries), $text);

        $type = MediaItemType::fromTabSlug(is_string($request->query('tab')) ? $request->query('tab') : '');

        if ($type === null || ! in_array($type, SearchSuggestions::TYPES, true)) {
            $type = collect(SearchSuggestions::TYPES)->first(fn (MediaItemType $type): bool => ($counts[$type->value] ?? 0) > 0) ?? MediaItemType::Movie;
        }

        $inScope = $libraries->filter(fn (Library $library): bool => in_array($type, MediaItemType::tabsFor($library->type), true))->values();
        $timezone = $settings->timezone();
        $state = CatalogState::fromInput($type, FilterRegistry::for($type, $timezone, $inScope), $request->query());
        $scope = new CatalogScope($text === '' ? [] : self::ids($inScope), $type, $text === '' ? null : $text);
        $page = new CatalogPage($scope, $state, $timezone, $request->url(), $request->query(), $counts[$type->value] ?? 0);

        return Inertia::render('search/index', [
            'library' => null,
            'tabs' => array_map(fn (MediaItemType $tabType): array => [
                'slug' => $tabType->tabSlug(),
                'label' => $tabType->pluralLabel(),
                'href' => self::href($text, $tabType),
                'active' => $tabType === $type,
                'count' => $counts[$tabType->value] ?? 0,
            ], SearchSuggestions::TYPES),
            'tab' => ['slug' => $type->tabSlug(), 'type' => $type->value, 'label' => $type->pluralLabel()],
            ...$page->props(),
            'resetHref' => self::href($text, $type),
            'views' => null,
            'q' => $text,
        ]);
    }

    public function suggest(Request $request, SearchSuggestions $search): JsonResponse
    {
        $text = self::text($request);
        $libraryIds = mb_strlen($text) < SearchSuggestions::MIN_LENGTH ? [] : self::ids(Library::query()->visibleTo($request->user())->get(['id']));

        return response()->json([
            'query' => $text,
            'groups' => $search->groups($libraryIds, $text),
        ]);
    }

    /**
     * The search page on one tab, without filters.
     */
    private static function href(string $text, MediaItemType $type): string
    {
        return route('search', ['q' => $text, 'tab' => $type->tabSlug()], false);
    }

    /**
     * @param  Collection<int, Library>  $libraries
     * @return list<int>
     */
    private static function ids(Collection $libraries): array
    {
        return array_values($libraries->map(fn (Library $library): int => $library->id)->all());
    }

    private static function text(Request $request): string
    {
        $text = $request->query('q');

        return is_string($text) ? mb_substr(trim($text), 0, self::MAX_LENGTH) : '';
    }
}
