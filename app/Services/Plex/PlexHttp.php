<?php

namespace App\Services\Plex;

use App\Contracts\MediaServerException;
use App\Support\Settings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared request setup for plex.tv and Plex Media Server calls.
 *
 * Tokens always travel in the X-Plex-Token header, never in a URL, so they cannot end up in logs or
 * exception messages. TLS verification is never turned off.
 */
class PlexHttp
{
    public const int CONNECT_TIMEOUT = 3;

    /** Total time for a reachability test of one address. */
    public const int TEST_TIMEOUT = 4;

    /** Total time for any other call. */
    public const int TIMEOUT = 10;

    /** Total time for one sync request (a page of a large library or a batch of full items). */
    public const int SYNC_TIMEOUT = 30;

    public const string PRODUCT = 'Omniscient';

    /** cURL error codes for TLS handshake and certificate failures. */
    private const array TLS_ERRORS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91];

    public function __construct(private readonly Settings $settings) {}

    public function request(?string $token = null, int $timeout = self::TIMEOUT): PendingRequest
    {
        return $this->configure(Http::withOptions([]), $token, $timeout);
    }

    /**
     * Apply the Plex headers and timeouts to a request (for example one inside Http::pool()).
     */
    public function configure(PendingRequest $request, ?string $token = null, int $timeout = self::TIMEOUT): PendingRequest
    {
        return $request
            ->acceptJson()
            ->withHeaders($this->headers($token))
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout($timeout);
    }

    /**
     * @return array<string, string>
     */
    public function headers(?string $token = null): array
    {
        $headers = [
            'X-Plex-Product' => self::PRODUCT,
            'X-Plex-Version' => $this->version(),
            'X-Plex-Client-Identifier' => $this->clientIdentifier(),
            'X-Plex-Platform' => $this->platform(),
            'X-Plex-Device' => self::PRODUCT,
            'X-Plex-Device-Name' => self::PRODUCT,
        ];

        if ($token !== null) {
            $headers['X-Plex-Token'] = $token;
        }

        return $headers;
    }

    public function clientIdentifier(): string
    {
        return $this->settings->plexClientIdentifier();
    }

    public function version(): string
    {
        return config()->string('omniscient.version');
    }

    public function platform(): string
    {
        return PHP_OS_FAMILY;
    }

    /**
     * A short, admin-facing reason for a failed connection (timeouts, DNS, refused, TLS).
     */
    public static function connectionError(Throwable $exception): string
    {
        $message = $exception->getMessage();
        $code = preg_match('/cURL error (\d+)/', $message, $matches) === 1 ? (int) $matches[1] : null;

        return match (true) {
            in_array($code, self::TLS_ERRORS, true) || Str::contains($message, ['SSL', 'certificate'], ignoreCase: true) => 'The TLS certificate is not valid for this address. Use the plex.direct address or http:// instead.',
            $code === 28 || Str::contains($message, 'timed out', ignoreCase: true) => 'Timed out.',
            $code === 6 || Str::contains($message, 'resolve host', ignoreCase: true) => 'The host name could not be resolved.',
            $code === 7 || Str::contains($message, ['refused', 'Failed to connect'], ignoreCase: true) => 'Connection refused or host unreachable.',
            default => 'Could not connect.',
        };
    }

    /**
     * A short, admin-facing reason for an unsuccessful PMS response.
     */
    public static function responseError(Response $response): string
    {
        return match (true) {
            $response->status() === 401 => 'Plex rejected the token.',
            $response->status() === 503 => 'The server is starting up or under maintenance. Try again shortly.',
            default => "Unexpected response (HTTP {$response->status()}).",
        };
    }

    /**
     * The decoded JSON body of a PMS answer. Plex passes text from media files (music tags especially) through
     * as it is, so a body that does not decode is read again with invalid UTF-8 replaced and raw control
     * characters turned into spaces.
     *
     * @return mixed null when the body still cannot be read (json_last_error_msg() says why)
     */
    public static function json(Response $response): mixed
    {
        $body = $response->body();
        $decoded = json_decode($body, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return json_decode(strtr($body, implode(array_map(chr(...), range(0, 31))), str_repeat(' ', 32)), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * The MediaContainer of a PMS answer.
     *
     * @return array<array-key, mixed>
     *
     * @throws MediaServerException when the body cannot be read or holds no MediaContainer
     */
    public static function container(Response $response): array
    {
        $body = self::json($response);

        if (is_array($body) && is_array($body['MediaContainer'] ?? null)) {
            return $body['MediaContainer'];
        }

        $size = strlen($response->body());
        $contentType = trim(explode(';', $response->header('Content-Type'))[0]);
        $details = 'HTTP '.$response->status().', '.($contentType === '' ? 'no content type' : $contentType).', '.number_format($size).' bytes';

        throw new MediaServerException(match (true) {
            $size === 0 => "The server sent an empty answer ({$details}).",
            $body === null && json_last_error() !== JSON_ERROR_NONE => "The server's answer could not be read ({$details}): ".json_last_error_msg().'.',
            default => "The server's answer had no MediaContainer ({$details}).",
        });
    }

    /**
     * Response time in milliseconds, when the transport reported it.
     */
    public static function latency(Response $response): ?int
    {
        $seconds = $response->handlerStats()['total_time'] ?? null;

        return is_numeric($seconds) ? (int) round((float) $seconds * 1000) : null;
    }
}
