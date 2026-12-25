<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\MediaItemType;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\SavedView;
use App\Models\User;
use App\Services\Catalog\CatalogState;
use App\Services\Catalog\FilterRegistry;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Inertia\Inertia;

/**
 * Named saved views: a signed-in user's filters, sort and mode for one library tab (SPEC Q38). Only the
 * owner can see or change a view; anyone else gets a 404.
 */
class SavedViewController extends Controller
{
    public function __construct(private readonly Settings $settings) {}

    public function store(Request $request, Library $library, string $tab): RedirectResponse
    {
        $user = self::user($request);
        abort_unless($library->isVisibleTo($user), 404);

        $type = MediaItemType::fromTabSlug($tab);
        abort_unless($type !== null && in_array($type, MediaItemType::tabsFor($library->type), true), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', self::uniqueName($user, $library->id, $type)],
            'query' => ['nullable', 'string', 'max:4000'],
        ], self::messages());

        $user->savedViews()->create([
            'library_id' => $library->id,
            'item_type' => $type,
            'name' => $validated['name'],
            'query' => $this->canonical($type, $validated['query'] ?? null),
        ]);

        Inertia::flash('status', 'view-saved');

        return back();
    }

    public function update(Request $request, SavedView $savedView): RedirectResponse
    {
        $user = self::user($request);
        abort_unless($savedView->user_id === $user->id, 404);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100', self::uniqueName($user, $savedView->library_id, $savedView->item_type)->ignore($savedView->id)],
            'query' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ], self::messages());

        if (array_key_exists('name', $validated)) {
            $savedView->name = $validated['name'];
        }

        if (array_key_exists('query', $validated)) {
            $savedView->query = $this->canonical($savedView->item_type, $validated['query']);
        }

        $savedView->save();

        Inertia::flash('status', 'view-updated');

        return back();
    }

    public function destroy(Request $request, SavedView $savedView): RedirectResponse
    {
        abort_unless($savedView->user_id === self::user($request)->id, 404);

        $savedView->delete();

        Inertia::flash('status', 'view-deleted');

        return back();
    }

    /**
     * The query as the library page would canonicalise it: unknown keys and invalid values dropped, keys in
     * a fixed order, no page.
     */
    private function canonical(MediaItemType $type, ?string $query): string
    {
        parse_str(ltrim($query ?? '', '?'), $input);

        return CatalogState::fromInput($type, FilterRegistry::for($type, $this->settings->timezone()), $input)->canonicalQuery();
    }

    private static function uniqueName(User $user, int $libraryId, MediaItemType $type): Unique
    {
        return Rule::unique('saved_views', 'name')
            ->where('user_id', $user->id)
            ->where('library_id', $libraryId)
            ->where('item_type', $type->value);
    }

    /**
     * @return array<string, string>
     */
    private static function messages(): array
    {
        return ['name.unique' => __('You already have a view with this name.')];
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
