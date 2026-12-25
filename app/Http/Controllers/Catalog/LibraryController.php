<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\MediaItemType;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\SavedView;
use App\Services\Catalog\CatalogPage;
use App\Services\Catalog\CatalogScope;
use App\Services\Catalog\CatalogState;
use App\Services\Catalog\FilterRegistry;
use App\Support\Settings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A library page: one tab per item level (TV: shows, episodes; music: artists, albums, tracks) with
 * filters, sort, grid/table and infinite scroll (SPEC Q33, Q38).
 */
class LibraryController extends Controller
{
    public function show(Request $request, Settings $settings, Library $library, ?string $tab = null): Response
    {
        $viewer = $request->user();
        abort_unless($library->isVisibleTo($viewer), 404);

        $tabs = MediaItemType::tabsFor($library->type);
        $type = $tab === null ? $tabs[0] : MediaItemType::fromTabSlug($tab);
        abort_unless($type !== null && in_array($type, $tabs, true), 404);

        $timezone = $settings->timezone();
        $state = CatalogState::fromInput($type, FilterRegistry::for($type, $timezone), $request->query());
        $page = new CatalogPage(new CatalogScope([$library->id], $type), $state, $timezone, $request->url(), $request->query());

        return Inertia::render('library/show', [
            'library' => ['id' => $library->id, 'title' => $library->title, 'type' => $library->type->value],
            'tabs' => array_map(fn (MediaItemType $tabType): array => [
                'slug' => $tabType->tabSlug(),
                'label' => $tabType->pluralLabel(),
                'href' => self::tabHref($library, $tabType),
                'active' => $tabType === $type,
            ], $tabs),
            'tab' => ['slug' => $type->tabSlug(), 'type' => $type->value, 'label' => $type->pluralLabel()],
            ...$page->props(),
            'resetHref' => self::tabHref($library, $type),
            'views' => fn (): ?array => $viewer === null ? null : $viewer->savedViews()
                ->where('library_id', $library->id)
                ->where('item_type', $type->value)
                ->orderBy('name')
                ->get(['id', 'name', 'query'])
                ->map(fn (SavedView $view): array => ['id' => $view->id, 'name' => $view->name, 'query' => $view->query])
                ->all(),
        ]);
    }

    /**
     * The URL of a library tab without a query.
     */
    public static function tabHref(Library $library, MediaItemType $type): string
    {
        return route('libraries.show', ['library' => $library->id, 'tab' => $type->tabSlug()], false);
    }
}
