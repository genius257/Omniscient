<?php

namespace App\Services\Artwork;

use App\Contracts\MediaServerException;
use App\Models\MediaItem;
use App\Services\Plex\PlexArtwork;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Item artwork cached on the local disk (storage/, which is /config/storage in the container) under
 * artwork/{server id}/{sha1 of "path|kind|width"}.{jpg|png|webp}. A miss fetches the image from the item's
 * server. Plex puts a timestamp in artwork paths, so changed artwork gets a new file. Nothing removes old
 * files yet.
 */
class ArtworkCache
{
    /** Largest image accepted from a server, in bytes. */
    public const int MAX_BYTES = 10 * 1024 * 1024;

    /**
     * Accepted content types and the extension each is cached under.
     *
     * @var array<string, string>
     */
    private const array EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(private readonly PlexArtwork $plex) {}

    /**
     * The item's image of this kind at a cache width (see ArtworkKind::width()), or null when the item has
     * none or its server did not return a usable image.
     */
    public function image(MediaItem $item, ArtworkKind $kind, int $width): ?ArtworkImage
    {
        $path = $kind->pathOf($item);

        if ($path === null) {
            return null;
        }

        $base = 'artwork/'.$item->library->media_server_id.'/'.sha1("{$path}|{$kind->value}|{$width}");

        return $this->cached($base) ?? $this->fetch($item, $path, $kind, $width, $base);
    }

    private function cached(string $base): ?ArtworkImage
    {
        foreach (self::EXTENSIONS as $contentType => $extension) {
            $file = "{$base}.{$extension}";
            $contents = $this->disk()->exists($file) ? $this->disk()->get($file) : null;

            if ($contents !== null) {
                return new ArtworkImage(basename($file), $contentType, $contents);
            }
        }

        return null;
    }

    private function fetch(MediaItem $item, string $path, ArtworkKind $kind, int $width, string $base): ?ArtworkImage
    {
        $server = $item->library->mediaServer;

        try {
            $response = $this->plex->transcode($server->base_url, $server->access_token, $path, $width, $kind->height($width));
        } catch (MediaServerException) {
            return null;
        }

        $contentType = Str::lower(trim(Str::before($response->header('Content-Type'), ';')));
        $extension = self::EXTENSIONS[$contentType] ?? null;
        $contents = $response->body();

        if (! $response->successful() || $extension === null || $contents === '' || strlen($contents) > self::MAX_BYTES) {
            return null;
        }

        $file = "{$base}.{$extension}";
        $this->store($file, $contents);

        return new ArtworkImage(basename($file), $contentType, $contents);
    }

    /**
     * Write to a temporary file, then rename it into place, so a concurrent request never reads a
     * half-written image. A failed write only means the next request fetches the image again.
     */
    private function store(string $file, string $contents): void
    {
        $temporary = $file.'.'.Str::random(16).'.tmp';

        if ($this->disk()->put($temporary, $contents) && ! $this->disk()->move($temporary, $file)) {
            $this->disk()->delete($temporary);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
