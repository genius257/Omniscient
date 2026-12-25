<?php

namespace App\Services\Plex;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * The plex.tv calls used to link servers: PIN sign-in (legacy tokens, no JWT) and the account's resources.
 * Omniscient uses the sign-in only to find servers; it is never a user login.
 */
class PlexTv
{
    public const string PINS_URL = 'https://plex.tv/api/v2/pins';

    public const string RESOURCES_URL = 'https://clients.plex.tv/api/v2/resources';

    public const string AUTH_URL = 'https://app.plex.tv/auth#?';

    public function __construct(private readonly PlexHttp $http) {}

    /**
     * Create a strong PIN. The Origin header must match the forward URL's origin, or the plex.tv
     * auth page may refuse to forward back.
     *
     * @throws PlexTvException
     */
    public function createPin(string $forwardUrl): PlexPin
    {
        try {
            $response = $this->http->request()
                ->withHeaders(['Origin' => self::origin($forwardUrl)])
                ->send('POST', self::PINS_URL.'?strong=true');
        } catch (ConnectionException $exception) {
            throw new PlexTvException('plex.tv could not be reached: '.PlexHttp::connectionError($exception));
        }

        if ($response->status() === 429) {
            throw new PlexTvException('plex.tv is rate limiting requests from this server. Wait a few minutes and try again.');
        }

        $id = PlexValues::int($response->json('id'));
        $code = PlexValues::string($response->json('code'));

        if (! $response->successful() || $id === null || $code === null) {
            throw new PlexTvException("plex.tv did not create a sign-in code (HTTP {$response->status()}).");
        }

        return new PlexPin($id, $code, $this->expiry($response->json('expiresAt'), $response->json('expiresIn')));
    }

    /**
     * The plex.tv page where the admin signs in and approves the PIN.
     */
    public function authUrl(PlexPin $pin, string $forwardUrl): string
    {
        return self::AUTH_URL.http_build_query([
            'clientID' => $this->http->clientIdentifier(),
            'code' => $pin->code,
            'forwardUrl' => $forwardUrl,
            'context' => ['device' => [
                'product' => PlexHttp::PRODUCT,
                'version' => $this->http->version(),
                'platform' => $this->http->platform(),
                'deviceName' => PlexHttp::PRODUCT,
            ]],
        ], encoding_type: PHP_QUERY_RFC3986);
    }

    /**
     * Poll a PIN once. The response body is never logged: it includes the caller's location.
     */
    public function checkPin(int $id): PinCheck
    {
        try {
            $response = $this->http->request()->get(self::PINS_URL.'/'.$id);
        } catch (ConnectionException) {
            return PinCheck::waiting();
        }

        if ($response->status() === 429) {
            $retryAfter = PlexValues::int($response->header('Retry-After'));

            return PinCheck::rateLimited(max(5, $retryAfter ?? 30));
        }

        $token = $response->successful() ? PlexValues::string($response->json('authToken')) : null;

        return $token !== null && $token !== '' ? PinCheck::authorized($token) : PinCheck::waiting();
    }

    /**
     * Servers the account can use (owned and shared), with their connections and access tokens.
     *
     * @return list<PlexResource>
     *
     * @throws PlexTvException
     */
    public function servers(string $accountToken): array
    {
        try {
            $response = $this->http->request($accountToken)->get(self::RESOURCES_URL, [
                'includeHttps' => 1,
                'includeRelay' => 1,
                'includeIPv6' => 1,
            ]);
        } catch (ConnectionException $exception) {
            throw new PlexTvException('plex.tv could not be reached: '.PlexHttp::connectionError($exception));
        }

        if ($response->status() === 401) {
            throw new PlexTvException('plex.tv did not accept the sign-in.');
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new PlexTvException("plex.tv did not return the account's servers (HTTP {$response->status()}).");
        }

        $servers = [];

        foreach (array_filter($response->json(), is_array(...)) as $device) {
            $provides = explode(',', PlexValues::string($device['provides'] ?? null) ?? '');
            $resource = PlexResource::fromArray($device);

            if (in_array('server', $provides, true) && $resource->identifier !== '' && $resource->accessToken !== '') {
                $servers[] = $resource;
            }
        }

        return $servers;
    }

    private function expiry(mixed $expiresAt, mixed $expiresIn): CarbonImmutable
    {
        if (is_string($expiresAt)) {
            try {
                return CarbonImmutable::parse($expiresAt);
            } catch (Throwable) {
                // Fall back to expiresIn below.
            }
        }

        return Date::now()->toImmutable()->addSeconds(PlexValues::int($expiresIn) ?? 1800);
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url);
        $scheme = $parts['scheme'] ?? 'http';
        $host = $parts['host'] ?? 'localhost';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }
}
