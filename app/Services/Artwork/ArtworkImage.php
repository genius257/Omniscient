<?php

namespace App\Services\Artwork;

/**
 * A cached artwork image. `name` is its cache file name, which also serves as its ETag.
 */
final readonly class ArtworkImage
{
    public function __construct(
        public string $name,
        public string $contentType,
        public string $contents,
    ) {}
}
