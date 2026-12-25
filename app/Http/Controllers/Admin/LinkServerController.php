<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\MediaServerException;
use App\Contracts\ServerLibrary;
use App\Enums\LibraryType;
use App\Enums\MediaServerType;
use App\Enums\MinimumRole;
use App\Http\Controllers\Controller;
use App\Models\Library;
use App\Models\MediaServer;
use App\Services\Plex\PlexConnection;
use App\Services\Plex\PlexConnectionTester;
use App\Services\Plex\PlexResource;
use App\Services\Plex\PlexServer;
use App\Services\Plex\PlexTv;
use App\Services\Plex\PlexTvException;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin: link a Plex server in steps (sign in with plex.tv, pick a server, pick an address, pick libraries),
 * or with a URL and token. The flow's state lives encrypted in the session under one key and is cleared on
 * store and cancel. Tokens never reach the browser.
 *
 * @phpstan-type LinkedServerState array{identifier: string, name: string, owned: bool|null, version: string|null, platform: string|null, token: string, connections: list<array<array-key, mixed>>}
 * @phpstan-type LibraryState array{key: string, title: string, type: string|null, serverType: string, uuid: string|null}
 * @phpstan-type LinkState array{pin?: array{id: int, expiresAt: string, retryAfter?: string}, servers?: list<array<array-key, mixed>>, server?: LinkedServerState, address?: string, libraries?: list<LibraryState>}
 */
class LinkServerController extends Controller
{
    private const string SESSION_KEY = 'admin.link-server';

    public function __construct(
        private readonly PlexTv $plexTv,
        private readonly PlexConnectionTester $tester,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $state = $this->state($request);

        if (isset($state['pin'])) {
            $state = $this->pollPin($request, $state);

            if ($state instanceof RedirectResponse) {
                return $state;
            }
        }

        $props = [
            'step' => 'sign-in',
            'signIn' => ['waiting' => isset($state['pin']), 'expiresAt' => $state['pin']['expiresAt'] ?? null],
            'minimumRoles' => MinimumRole::options(),
        ];

        if (isset($state['server'], $state['address'], $state['libraries'])) {
            $props = [...$props, ...$this->librariesStep($state['server'], $state['address'], $state['libraries'])];
        } elseif (isset($state['server'])) {
            $server = $state['server'];

            $props = [
                ...$props,
                'step' => 'address',
                'server' => $this->serverProps($server),
                'connections' => Inertia::defer(fn (): array => $this->testConnections($server)),
            ];
        } elseif (isset($state['servers'])) {
            $props = [...$props, 'step' => 'server', 'servers' => $this->serverChoices($state['servers'])];
        }

        return Inertia::render('admin/link-server', $props);
    }

    /**
     * Opened in a popup: create a plex.tv PIN and send the popup to plex.tv to approve it.
     */
    public function signIn(Request $request): RedirectResponse
    {
        $forwardUrl = route('admin.servers.link.signed-in');

        try {
            $pin = $this->plexTv->createPin($forwardUrl);
        } catch (PlexTvException $exception) {
            $this->forget($request);

            return $this->restart($exception->getMessage());
        }

        $this->put($request, ['pin' => ['id' => $pin->id, 'expiresAt' => $pin->expiresAt->toIso8601String()]]);

        return redirect()->away($this->plexTv->authUrl($pin, $forwardUrl));
    }

    /**
     * Where plex.tv sends the popup back after sign-in; the link page notices the token by polling.
     */
    public function signedIn(): Response
    {
        return Inertia::render('admin/link-server-signed-in');
    }

    public function chooseServer(Request $request): RedirectResponse
    {
        $state = $this->state($request);

        if (! isset($state['servers'])) {
            return $this->outOfOrder($request);
        }

        $resources = array_map(fn (array $resource): PlexResource => PlexResource::fromArray($resource), $state['servers']);

        $validated = $request->validate(
            ['identifier' => ['required', 'string', Rule::in(array_map(fn (PlexResource $resource): string => $resource->identifier, $resources))]],
            ['identifier.in' => __('Choose one of the listed servers.')],
        );

        $resource = collect($resources)->firstOrFail(fn (PlexResource $resource): bool => $resource->identifier === $validated['identifier']);

        $state['server'] = [
            'identifier' => $resource->identifier,
            'name' => $resource->name,
            'owned' => $resource->owned,
            'version' => $resource->version,
            'platform' => $resource->platform,
            'token' => $resource->accessToken,
            'connections' => array_map(fn (PlexConnection $connection): array => $connection->toArray(), $resource->connections),
        ];
        unset($state['address'], $state['libraries']);

        $this->put($request, $state);

        return to_route('admin.servers.link');
    }

    public function chooseAddress(Request $request): RedirectResponse
    {
        $state = $this->state($request);

        if (! isset($state['server']) || $state['server']['connections'] === []) {
            return $this->outOfOrder($request);
        }

        $server = $state['server'];

        $validated = $request->validate(
            ['uri' => ['required', 'string', Rule::in(array_column($this->candidates($server), 'uri'))]],
            ['uri.in' => __('Choose one of the listed addresses.')],
        );

        $uri = $validated['uri'];
        $status = $this->tester->test([['uri' => $uri, 'token' => $server['token'], 'identifier' => $server['identifier']]])[0];

        if (! $status->online) {
            return back()->withErrors(['uri' => __('Omniscient could not reach the server at this address: :reason', ['reason' => $status->error])]);
        }

        try {
            $libraries = PlexServer::at($uri, $server['token'])->libraries();
        } catch (MediaServerException $exception) {
            return back()->withErrors(['uri' => __('Omniscient could not read the libraries at this address: :reason', ['reason' => $exception->getMessage()])]);
        }

        $state['server']['version'] = $status->identity->version ?? $server['version'];
        $state['server']['platform'] = $status->identity->platform ?? $server['platform'];
        $state['address'] = $uri;
        $state['libraries'] = $this->libraryState($libraries);

        $this->put($request, $state);

        return to_route('admin.servers.link');
    }

    /**
     * Link with a URL and token instead of plex.tv (skips the server and address steps).
     */
    public function manual(Request $request): RedirectResponse
    {
        $request->merge(['url' => trim($request->string('url')->toString())]);

        // The token is never flashed back into the session as old input. Query strings, fragments and user
        // info are refused so a token pasted into the address can never be stored or shown as the address.
        $validator = Validator::make($request->only('url', 'token'), [
            'url' => ['bail', 'required', 'string', 'max:512', 'not_regex:/[?#@]/', 'url:http,https'],
            'token' => ['required', 'string', 'max:255'],
        ], [
            'url.not_regex' => __('Enter only the server address, for example http://192.168.1.10:32400. Put the token in the token field.'),
            'url.url' => __('Enter a full address starting with http:// or https://.'),
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator);
        }

        /** @var array{url: string, token: string} $validated */
        $validated = $validator->validated();
        $validated['url'] = PlexServer::normalizeBaseUrl($validated['url']);
        $plex = PlexServer::at($validated['url'], $validated['token']);

        try {
            $identity = $plex->identity();
            $libraries = $plex->libraries();
        } catch (MediaServerException $exception) {
            return back()->withErrors($exception->unauthorized
                ? ['token' => __('Plex rejected this token.')]
                : ['url' => __('Omniscient could not reach a Plex server at this address: :reason', ['reason' => $exception->getMessage()])]);
        }

        $this->put($request, [
            'server' => [
                'identifier' => $identity->identifier,
                'name' => $identity->name,
                'owned' => null,
                'version' => $identity->version,
                'platform' => $identity->platform,
                'token' => $validated['token'],
                'connections' => [],
            ],
            'address' => $validated['url'],
            'libraries' => $this->libraryState($libraries),
        ]);

        return to_route('admin.servers.link');
    }

    public function store(Request $request): RedirectResponse
    {
        $state = $this->state($request);

        if (! isset($state['server'], $state['address'], $state['libraries'])) {
            return $this->outOfOrder($request);
        }

        $libraries = $this->libraries($state['libraries']);
        $supportedKeys = array_values(array_map(
            fn (ServerLibrary $library): string => $library->key,
            array_filter($libraries, fn (ServerLibrary $library): bool => $library->supported()),
        ));

        $validated = $request->validate([
            'libraries' => ['sometimes', 'array'],
            'libraries.*' => ['array:key,sync,minimum_role'],
            'libraries.*.key' => ['required', 'string', 'distinct', Rule::in($supportedKeys)],
            'libraries.*.sync' => ['required', 'boolean'],
            'libraries.*.minimum_role' => ['required', Rule::enum(MinimumRole::class)],
        ], [
            'libraries.*.key.in' => __('This library is not on the server.'),
        ]);

        $settings = [];

        /** @var array{key: string, sync: bool|int|string, minimum_role: string} $choice */
        foreach ($validated['libraries'] ?? [] as $choice) {
            $settings[$choice['key']] = [
                'sync' => filter_var($choice['sync'], FILTER_VALIDATE_BOOLEAN),
                'minimum_role' => MinimumRole::from($choice['minimum_role']),
            ];
        }

        $server = $state['server'];

        $created = DB::transaction(function () use ($server, $state, $libraries, $settings): bool {
            $mediaServer = MediaServer::query()->firstOrNew([
                'type' => MediaServerType::Plex,
                'identifier' => $server['identifier'],
            ]);
            $created = ! $mediaServer->exists;

            $mediaServer->fill([
                'name' => $server['name'],
                'base_url' => $state['address'],
                'access_token' => $server['token'],
                'version' => $server['version'],
                'platform' => $server['platform'],
                'owned' => $server['owned'] ?? $mediaServer->owned,
                'last_seen_at' => Date::now(),
            ])->save();

            $mediaServer->syncLibraries($libraries, $settings);

            return $created;
        });

        $this->forget($request);

        return to_route('admin.servers.index')->with('status', $created ? 'server-linked' : 'server-updated');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $this->forget($request);

        return $request->boolean('restart')
            ? to_route('admin.servers.link')
            : to_route('admin.servers.index');
    }

    /**
     * Check a pending PIN with plex.tv (once per page load). Returns the new state, or a redirect when the
     * sign-in expired or the servers could not be listed.
     *
     * @param  LinkState  $state
     * @return LinkState|RedirectResponse
     */
    private function pollPin(Request $request, array $state): array|RedirectResponse
    {
        $pin = $state['pin'] ?? null;

        if ($pin === null) {
            return $state;
        }

        $now = Date::now();

        if ($now->greaterThanOrEqualTo(CarbonImmutable::parse($pin['expiresAt']))) {
            $this->forget($request);

            return $this->restart(__('The plex.tv sign-in expired. Start over.'));
        }

        if (isset($pin['retryAfter']) && $now->lessThan(CarbonImmutable::parse($pin['retryAfter']))) {
            return $state;
        }

        $check = $this->plexTv->checkPin($pin['id']);

        if ($check->isRateLimited()) {
            $state['pin']['retryAfter'] = $now->addSeconds((int) $check->retryAfterSeconds)->toIso8601String();
            $this->put($request, $state);

            return $state;
        }

        if ($check->authToken === null) {
            return $state;
        }

        try {
            $servers = $this->plexTv->servers($check->authToken);
        } catch (PlexTvException $exception) {
            $this->forget($request);

            return $this->restart($exception->getMessage().' '.__('Start over.'));
        }

        $state = ['servers' => array_map(fn (PlexResource $resource): array => $resource->toArray(), $servers)];
        $this->put($request, $state);

        return $state;
    }

    /**
     * The servers found on the account, owned ones first.
     *
     * @param  list<array<array-key, mixed>>  $resources
     * @return array<int, array{identifier: string, name: string, owned: bool, version: string|null, platform: string|null, online: bool, linked: bool}>
     */
    private function serverChoices(array $resources): array
    {
        $linked = MediaServer::query()->where('type', MediaServerType::Plex)->pluck('identifier')->all();

        return collect($resources)
            ->map(fn (array $resource): PlexResource => PlexResource::fromArray($resource))
            ->sortBy([
                fn (PlexResource $a, PlexResource $b): int => $b->owned <=> $a->owned,
                fn (PlexResource $a, PlexResource $b): int => strnatcasecmp($a->name, $b->name),
            ])
            ->map(fn (PlexResource $resource): array => [
                'identifier' => $resource->identifier,
                'name' => $resource->name,
                'owned' => $resource->owned,
                'version' => $resource->version,
                'platform' => $resource->platform,
                'online' => $resource->online,
                'linked' => in_array($resource->identifier, $linked, true),
            ])
            ->values()
            ->all();
    }

    /**
     * Props of the libraries step. A server that is already linked keeps its stored library settings;
     * new libraries are prefilled with sync on and minimum role guest.
     *
     * @param  LinkedServerState  $server
     * @param  list<LibraryState>  $libraryState
     * @return array<string, mixed>
     */
    private function librariesStep(array $server, string $address, array $libraryState): array
    {
        $libraries = $this->libraries($libraryState);
        $stored = $this->linkedServer($server['identifier'])?->libraries()->get()->keyBy('key');

        $supported = array_values(array_filter($libraries, fn (ServerLibrary $library): bool => $library->supported()));
        $unsupported = array_values(array_filter($libraries, fn (ServerLibrary $library): bool => ! $library->supported()));

        return [
            'step' => 'libraries',
            'server' => $this->serverProps($server),
            'address' => $address,
            'libraries' => array_map(function (ServerLibrary $library) use ($stored): array {
                $existing = $stored?->get($library->key);
                $type = $library->type ?? LibraryType::Movie;

                return [
                    'key' => $library->key,
                    'title' => $library->title,
                    'type' => $type->value,
                    'typeLabel' => $type->label(),
                    'sync' => $existing instanceof Library ? $existing->sync_enabled : true,
                    'minimumRole' => ($existing instanceof Library ? $existing->minimum_role : MinimumRole::Guest)->value,
                ];
            }, $supported),
            'unsupportedLibraries' => array_map(fn (ServerLibrary $library): array => [
                'title' => $library->title,
                'type' => $library->serverType,
            ], $unsupported),
        ];
    }

    /**
     * Test every candidate address of the chosen server from the Omniscient server.
     *
     * @param  LinkedServerState  $server
     * @return list<array{uri: string, kind: string, protocol: string, reachable: bool, latencyMs: int|null, error: string|null, recommended: bool}>
     */
    private function testConnections(array $server): array
    {
        $candidates = $this->candidates($server);

        $statuses = $this->tester->test(array_map(fn (array $candidate): array => [
            'uri' => $candidate['uri'],
            'token' => $server['token'],
            'identifier' => $server['identifier'],
        ], $candidates));

        $recommended = null;

        foreach ($candidates as $index => $candidate) {
            if ($statuses[$index]->online) {
                $recommended = $index;
                break;
            }
        }

        return array_map(fn (array $candidate, int $index): array => [
            'uri' => $candidate['uri'],
            'kind' => $candidate['kind'],
            'protocol' => $candidate['protocol'],
            'reachable' => $statuses[$index]->online,
            'latencyMs' => $statuses[$index]->latencyMs,
            'error' => $statuses[$index]->error,
            'recommended' => $index === $recommended,
        ], $candidates, array_keys($candidates));
    }

    /**
     * @param  LinkedServerState  $server
     * @return list<array{uri: string, kind: 'local'|'remote', protocol: 'http'|'https'}>
     */
    private function candidates(array $server): array
    {
        return (new PlexResource(
            identifier: $server['identifier'],
            name: $server['name'],
            owned: $server['owned'] ?? false,
            version: $server['version'],
            platform: $server['platform'],
            online: true,
            accessToken: $server['token'],
            connections: array_map(PlexConnection::fromArray(...), $server['connections']),
        ))->candidates();
    }

    /**
     * @param  LinkedServerState  $server
     * @return array{identifier: string, name: string, owned: bool|null, version: string|null, platform: string|null, linked: bool}
     */
    private function serverProps(array $server): array
    {
        return [
            'identifier' => $server['identifier'],
            'name' => $server['name'],
            'owned' => $server['owned'],
            'version' => $server['version'],
            'platform' => $server['platform'],
            'linked' => $this->linkedServer($server['identifier']) !== null,
        ];
    }

    private function linkedServer(string $identifier): ?MediaServer
    {
        return MediaServer::query()->where('type', MediaServerType::Plex)->where('identifier', $identifier)->first();
    }

    /**
     * @param  list<ServerLibrary>  $libraries
     * @return list<LibraryState>
     */
    private function libraryState(array $libraries): array
    {
        return array_map(fn (ServerLibrary $library): array => [
            'key' => $library->key,
            'title' => $library->title,
            'type' => $library->type?->value,
            'serverType' => $library->serverType,
            'uuid' => $library->uuid,
        ], $libraries);
    }

    /**
     * @param  list<LibraryState>  $state
     * @return list<ServerLibrary>
     */
    private function libraries(array $state): array
    {
        return array_map(fn (array $library): ServerLibrary => new ServerLibrary(
            key: $library['key'],
            title: $library['title'],
            type: LibraryType::tryFrom((string) $library['type']),
            serverType: $library['serverType'],
            uuid: $library['uuid'],
        ), $state);
    }

    private function outOfOrder(Request $request): RedirectResponse
    {
        $this->forget($request);

        return $this->restart(__('This step is no longer available. Start over.'));
    }

    private function restart(string $message): RedirectResponse
    {
        return to_route('admin.servers.link')->withErrors(['link' => $message]);
    }

    /**
     * @return LinkState
     */
    private function state(Request $request): array
    {
        $encrypted = $request->session()->get(self::SESSION_KEY);

        if (! is_string($encrypted)) {
            return [];
        }

        try {
            $state = Crypt::decrypt($encrypted);
        } catch (DecryptException) {
            return [];
        }

        /** @var LinkState */
        return is_array($state) ? $state : [];
    }

    /**
     * @param  LinkState  $state
     */
    private function put(Request $request, array $state): void
    {
        $request->session()->put(self::SESSION_KEY, Crypt::encrypt($state));
    }

    private function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
