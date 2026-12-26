<?php

namespace App\Services\Plex;

use App\Contracts\MediaServerException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;

/**
 * Fetches item artwork and cast and crew photos from a Plex Media Server through its photo transcoder, scaled
 * on the server.
 */
class PlexArtwork
{
    /** Total time for one image (the server may have to scale a large original first). */
    public const int TIMEOUT = 15;

    public function __construct(private readonly PlexHttp $http) {}

    /**
     * GET /photo/:/transcode for an item path such as /library/metadata/123/thumb/1700000000, or for an
     * absolute URL such as a person's photo on Plex's metadata servers, scaled to cover the box (minSize=1)
     * and enlarged when smaller (upscale=1). The server reads the image itself, remote ones included; the
     * token travels only in the X-Plex-Token header. Unsuccessful responses are returned, not thrown.
     *
     * @throws MediaServerException when the server cannot be reached
     */
    public function transcode(string $baseUrl, string $token, string $path, int $width, int $height): Response
    {
        try {
            return $this->http->request($token, self::TIMEOUT)
                ->accept('image/*')
                ->get(PlexServer::normalizeBaseUrl($baseUrl).'/photo/:/transcode', [
                    'url' => $path,
                    'width' => $width,
                    'height' => $height,
                    'minSize' => 1,
                    'upscale' => 1,
                ]);
        } catch (ConnectionException $exception) {
            throw new MediaServerException(PlexHttp::connectionError($exception));
        }
    }
}
