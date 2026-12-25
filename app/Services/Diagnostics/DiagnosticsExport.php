<?php

namespace App\Services\Diagnostics;

use App\Contracts\MediaServerException;
use App\Enums\LibraryType;
use App\Models\Library;
use App\Models\MediaServer;
use App\Services\Plex\PlexHttp;
use App\Services\Plex\PlexServer;
use App\Services\Plex\PlexValues;
use App\Support\Settings;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Builds one diagnostics export (SPEC Q34): a scrubbed sample of the PMS responses a later full sync
 * reads, keyed by path and query so tests can replay them as HTTP fakes. Read-only and capped at
 * MAX_REQUESTS requests; per-item calls run concurrently.
 */
final class DiagnosticsExport
{
    public const int DEFAULT_ITEM_LIMIT = 10;

    public const int MAX_ITEM_LIMIT = 50;

    public const int MAX_REQUESTS = 300;

    public const int MAX_SEASONS_PER_SHOW = 100;

    public const int MAX_EPISODES_PER_SHOW = 200;

    public const int MAX_ALBUMS_PER_ARTIST = 10;

    public const int MAX_TRACKS_PER_ALBUM = 100;

    /** Stop sending requests once the kept response bodies reach this size (bytes). */
    public const int MAX_BODY_BYTES = 20 * 1024 * 1024;

    /** Requests sent at once; the byte budget is checked between batches. */
    private const int BATCH_SIZE = 24;

    /** Plex item type numbers for /library/sections/{key}/all. */
    private const array LIST_TYPES = ['movie' => 1, 'show' => 2, 'music' => 8];

    /** Plex rating keys are opaque strings; only these characters may go into a request path. */
    private const string RATING_KEY_PATTERN = '/^[A-Za-z0-9_-]{1,50}$/';

    /** Plex section keys are numbers; anything else never goes into a request path. */
    private const string SECTION_KEY_PATTERN = '/^\d{1,9}$/';

    private int $requests = 0;

    private int $bodyBytes = 0;

    private bool $truncated = false;

    /**
     * @var list<array{path: string, query: array<string, scalar>, status: int|null, error?: string, body: mixed}>
     */
    private array $responses = [];

    /**
     * Section key => anonymize, for every library an exported response belongs to (included libraries and
     * libraries of hand-picked items).
     *
     * @var array<string, bool>
     */
    private array $anonymize = [];

    /**
     * Section keys of the included libraries: only these appear in /library/sections and in the summary.
     *
     * @var array<string, true>
     */
    private array $included = [];

    private readonly PlexServer $plex;

    private readonly Scrubber $scrubber;

    /**
     * @param  array<int, array{included: bool, item_limit: int, anonymize: bool}>  $options  keyed by library id
     * @param  list<array{rating_key: string, library_id: int}>  $pickedItems
     */
    public function __construct(
        private readonly MediaServer $server,
        private readonly array $options,
        private readonly array $pickedItems,
    ) {
        $this->plex = PlexServer::at($server->base_url, $server->access_token);
        $this->scrubber = new Scrubber(new Pseudonyms, [
            $server->access_token,
            $server->identifier,
            parse_url($server->base_url, PHP_URL_HOST) ?: null,
            app(Settings::class)->plexClientIdentifier(),
        ], serverName: $server->name);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws MediaServerException when the server cannot be read at all
     */
    public function build(): array
    {
        $libraries = $this->server->libraries()->get()
            ->filter(fn (Library $library): bool => preg_match(self::SECTION_KEY_PATTERN, $library->key) === 1)
            ->keyBy('id');

        $listed = [];

        foreach ($this->options as $libraryId => $option) {
            $library = $libraries->get($libraryId);

            if ($library instanceof Library && $option['included']) {
                $this->anonymize[$library->key] = $option['anonymize'];
                $this->included[$library->key] = true;
                $listed[$library->key] = [$library, min(max(1, $option['item_limit']), self::MAX_ITEM_LIMIT)];
            }
        }

        $items = [];

        foreach ($this->pickedItems as $picked) {
            $library = $libraries->get($picked['library_id']);

            if ($library instanceof Library && preg_match(self::RATING_KEY_PATTERN, $picked['rating_key']) === 1) {
                $this->anonymize[$library->key] ??= $this->options[$library->id]['anonymize'] ?? $library->type !== LibraryType::Music;
                $items[$picked['rating_key']] = $library->key;
            }
        }

        $this->sections();

        $items = $this->lists($listed) + $items;
        $exported = $this->items($items);

        return [
            'format' => 'omniscient-diagnostics',
            'formatVersion' => 1,
            'generatedAt' => Date::now()->toIso8601String(),
            'omniscientVersion' => config()->string('omniscient.version'),
            'server' => [
                'type' => $this->server->type->value,
                'version' => $this->server->version,
                'platform' => $this->server->platform,
            ],
            'summary' => [
                'libraries' => count($this->included),
                'items' => $exported,
                'requests' => $this->requests,
                'truncated' => $this->truncated,
            ],
            'responses' => $this->responses,
        ];
    }

    /**
     * GET /library/sections, keeping only the exported libraries' entries.
     *
     * @throws MediaServerException
     */
    private function sections(): void
    {
        $this->requests++;
        $response = $this->plex->get('/library/sections');
        $this->bodyBytes += strlen($response->body());
        $body = $response->json();

        if (! is_array($body) || ! is_array($body['MediaContainer'] ?? null)) {
            throw new MediaServerException('This address did not answer like a Plex Media Server.');
        }

        $container = $body['MediaContainer'];
        $directories = PlexValues::list($container, 'Directory');
        unset($container['Directory']);

        $kept = [];

        foreach ($directories as $directory) {
            $key = PlexValues::string($directory['key'] ?? null);

            if ($key !== null && isset($this->included[$key])) {
                $kept[] = $this->scrubber->scrub($directory, $this->anonymize[$key]);
            }
        }

        $container = $this->scrubber->scrub($container, false);
        $container['size'] = count($kept);
        $container['Directory'] = $kept;

        $this->responses[] = ['path' => '/library/sections', 'query' => [], 'status' => $response->status(), 'body' => ['MediaContainer' => $container]];
    }

    /**
     * The first items of every included library.
     *
     * @param  array<array-key, array{0: Library, 1: int}>  $listed  section key => [library, item limit]
     * @return array<array-key, string> rating key => section key
     */
    private function lists(array $listed): array
    {
        $requests = [];

        foreach ($listed as $key => [$library, $limit]) {
            $key = (string) $key;
            $requests["list:{$key}"] = [
                'path' => "/library/sections/{$key}/all",
                'query' => [
                    'type' => self::LIST_TYPES[$library->type->value],
                    'includeGuids' => 1,
                    'X-Plex-Container-Start' => 0,
                    'X-Plex-Container-Size' => $limit,
                ],
                'section' => $key,
            ];
        }

        $items = [];

        foreach ($this->run($requests) as $requestKey => $body) {
            $request = $requests[$requestKey];
            $limit = $listed[$request['section']][1];

            foreach (array_slice(PlexValues::list(PlexValues::container($body), 'Metadata'), 0, $limit) as $item) {
                $ratingKey = PlexValues::string($item['ratingKey'] ?? null);

                if ($ratingKey !== null && preg_match(self::RATING_KEY_PATTERN, $ratingKey) === 1) {
                    $items[$ratingKey] = $request['section'];
                }
            }
        }

        return $items;
    }

    /**
     * Full metadata of each item, then its children and grandchildren as a full sync would read them:
     * shows -> seasons -> episodes (at most MAX_EPISODES_PER_SHOW), artists -> albums (at most
     * MAX_ALBUMS_PER_ARTIST) -> tracks, seasons -> episodes, albums -> tracks.
     *
     * @param  array<array-key, string>  $items  rating key => section key
     * @return int the number of items whose metadata was exported
     */
    private function items(array $items): int
    {
        $requests = [];

        foreach ($items as $ratingKey => $section) {
            $requests["item:{$ratingKey}"] = ['path' => "/library/metadata/{$ratingKey}", 'query' => [], 'section' => $section];
        }

        $exported = 0;
        $children = [];

        foreach ($this->run($requests) as $requestKey => $body) {
            $item = PlexValues::list(PlexValues::container($body), 'Metadata')[0] ?? null;

            if ($item === null) {
                continue;
            }

            $exported++;
            $ratingKey = substr($requestKey, strlen('item:'));
            $size = match (PlexValues::string($item['type'] ?? null)) {
                'show' => self::MAX_SEASONS_PER_SHOW,
                'season' => self::MAX_EPISODES_PER_SHOW,
                'artist' => self::MAX_ALBUMS_PER_ARTIST,
                'album' => self::MAX_TRACKS_PER_ALBUM,
                default => null,
            };

            if ($size !== null) {
                $children["children:{$ratingKey}"] = $this->childrenRequest($ratingKey, $size, $requests[$requestKey]['section']);
            }
        }

        $grandchildren = [];

        foreach ($this->run($children) as $requestKey => $body) {
            $episodeBudget = self::MAX_EPISODES_PER_SHOW;

            foreach (PlexValues::list(PlexValues::container($body), 'Metadata') as $child) {
                $ratingKey = PlexValues::string($child['ratingKey'] ?? null);
                $type = PlexValues::string($child['type'] ?? null);

                if ($ratingKey === null || preg_match(self::RATING_KEY_PATTERN, $ratingKey) !== 1) {
                    continue;
                }

                if ($type === 'season' && $episodeBudget > 0) {
                    $size = min(PlexValues::int($child['leafCount'] ?? null) ?? $episodeBudget, $episodeBudget);
                    $episodeBudget -= $size;
                } elseif ($type === 'album') {
                    $size = self::MAX_TRACKS_PER_ALBUM;
                } else {
                    continue;
                }

                if ($size > 0) {
                    $grandchildren["children:{$ratingKey}"] = $this->childrenRequest($ratingKey, $size, $children[$requestKey]['section']);
                }
            }
        }

        $this->run($grandchildren);

        return $exported;
    }

    /**
     * @return array{path: string, query: array<string, scalar>, section: string}
     */
    private function childrenRequest(string $ratingKey, int $size, string $section): array
    {
        return [
            'path' => "/library/metadata/{$ratingKey}/children",
            'query' => ['includeGuids' => 1, 'X-Plex-Container-Start' => 0, 'X-Plex-Container-Size' => $size],
            'section' => $section,
        ];
    }

    /**
     * Run requests concurrently, in batches, within the request cap and the body-size budget, and record
     * their scrubbed bodies.
     *
     * @param  array<string, array{path: string, query: array<string, scalar>, section: string}>  $requests
     * @return array<string, mixed> raw decoded bodies of the successful requests, keyed like $requests
     */
    private function run(array $requests): array
    {
        $bodies = [];

        foreach (array_chunk($requests, self::BATCH_SIZE, true) as $batch) {
            $remaining = max(0, self::MAX_REQUESTS - $this->requests);

            if ($this->bodyBytes >= self::MAX_BODY_BYTES || $remaining === 0) {
                $this->truncated = true;

                break;
            }

            if (count($batch) > $remaining) {
                $this->truncated = true;
                $batch = array_slice($batch, 0, $remaining, true);
            }

            $this->requests += count($batch);

            $results = $this->plex->getMany(array_map(
                fn (array $request): array => ['path' => $request['path'], 'query' => $request['query']],
                $batch,
            ));

            foreach ($batch as $key => $request) {
                $body = $this->record($request, $results[$key] ?? null);

                if ($body !== null) {
                    $bodies[$key] = $body;
                }
            }
        }

        return $bodies;
    }

    /**
     * @param  array{path: string, query: array<string, scalar>, section: string}  $request
     * @return array<array-key, mixed>|null the raw body of a successful response
     */
    private function record(array $request, Response|Throwable|null $result): ?array
    {
        $entry = ['path' => $request['path'], 'query' => $request['query']];

        if (! $result instanceof Response) {
            $this->responses[] = [
                ...$entry,
                'status' => null,
                'error' => $result === null ? 'Not sent.' : PlexHttp::connectionError($result),
                'body' => null,
            ];

            return null;
        }

        $this->bodyBytes += strlen($result->body());
        $body = PlexHttp::json($result);
        $body = is_array($body) ? $body : null;

        $this->responses[] = [
            ...$entry,
            'status' => $result->status(),
            'body' => $body === null ? null : $this->scrubber->scrub($body, $this->anonymize[$request['section']] ?? true),
        ];

        return $result->successful() ? $body : null;
    }
}
