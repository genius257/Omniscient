<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\MediaServerException;
use App\Enums\LibraryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DiagnosticsExportRequest;
use App\Models\Library;
use App\Models\MediaServer;
use App\Services\Diagnostics\DiagnosticsExport;
use App\Services\Plex\PlexServer;
use App\Services\Plex\PlexValues;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin: build a scrubbed diagnostics export of a server's library data (SPEC Q34). The export is returned
 * to the admin's browser only; Omniscient never sends it anywhere.
 */
class DiagnosticsController extends Controller
{
    /** Most search results returned to the item picker. */
    private const int SEARCH_RESULTS = 20;

    /** Item kinds the picker offers (the export reads each with its children). */
    private const array SEARCH_TYPES = ['movie', 'show', 'season', 'episode', 'artist', 'album', 'track'];

    public function index(): Response
    {
        $servers = MediaServer::query()
            ->with(['libraries' => fn ($query) => $query->orderBy('title')])
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/diagnostics', [
            'servers' => $servers->map(fn (MediaServer $server): array => [
                'id' => $server->id,
                'name' => $server->name,
                'libraries' => $server->libraries->map(fn (Library $library): array => [
                    'id' => $library->id,
                    'title' => $library->title,
                    'type' => $library->type->value,
                    'typeLabel' => $library->type->label(),
                    'anonymizeByDefault' => $library->type !== LibraryType::Music,
                ])->all(),
            ])->all(),
            'itemLimit' => ['default' => DiagnosticsExport::DEFAULT_ITEM_LIMIT, 'max' => DiagnosticsExport::MAX_ITEM_LIMIT],
        ]);
    }

    /**
     * Search the live server for items to add by hand; only items from its linked libraries are returned.
     */
    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'server' => ['required', 'integer', Rule::exists('media_servers', 'id')],
            'query' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        $server = MediaServer::query()->with('libraries')->findOrFail($request->integer('server'));
        $libraries = $server->libraries->keyBy('key');

        try {
            $results = PlexServer::at($server->base_url, $server->access_token)->search($validated['query']);
        } catch (MediaServerException $exception) {
            throw ValidationException::withMessages(['query' => __('Could not reach :name: :reason.', [
                'name' => $server->name,
                'reason' => rtrim($exception->getMessage(), '.'),
            ])]);
        }

        $items = [];

        foreach ($results as $result) {
            $ratingKey = PlexValues::string($result['ratingKey'] ?? null);
            $type = PlexValues::string($result['type'] ?? null);
            $library = $libraries->get(PlexValues::string($result['librarySectionID'] ?? null) ?? '');

            if ($ratingKey === null || isset($items[$ratingKey]) || ! $library instanceof Library || ! in_array($type, self::SEARCH_TYPES, true)) {
                continue;
            }

            $items[$ratingKey] = [
                'ratingKey' => $ratingKey,
                'title' => $this->searchTitle($result),
                'type' => $type,
                'year' => PlexValues::int($result['year'] ?? null),
                'libraryId' => $library->id,
            ];

            if (count($items) === self::SEARCH_RESULTS) {
                break;
            }
        }

        return response()->json(['items' => array_values($items)]);
    }

    public function export(DiagnosticsExportRequest $request): JsonResponse
    {
        $server = MediaServer::query()->findOrFail($request->integer('server'));

        try {
            $document = (new DiagnosticsExport($server, $request->libraryOptions(), $request->pickedItems()))->build();
        } catch (MediaServerException $exception) {
            throw ValidationException::withMessages(['server' => __('Could not reach :name: :reason.', [
                'name' => $server->name,
                'reason' => rtrim($exception->getMessage(), '.'),
            ])]);
        }

        return response()->json($document);
    }

    /**
     * Episodes, seasons, tracks and albums are shown with their show, album or artist ("Show · Episode").
     *
     * @param  array<array-key, mixed>  $result
     */
    private function searchTitle(array $result): string
    {
        $title = PlexValues::string($result['title'] ?? null) ?? '';
        $parent = match (PlexValues::string($result['type'] ?? null)) {
            'episode', 'track' => PlexValues::string($result['grandparentTitle'] ?? null),
            'season', 'album' => PlexValues::string($result['parentTitle'] ?? null),
            default => null,
        };

        return $parent === null || $parent === '' ? $title : "{$parent} · {$title}";
    }
}
