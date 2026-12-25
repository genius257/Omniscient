<?php

namespace App\Contracts;

use App\Enums\LibraryType;

/**
 * A library as the server reports it. `type` is null for kinds Omniscient does not support;
 * `serverType` is the server's own name for the kind (for example "photo").
 */
final readonly class ServerLibrary
{
    public function __construct(
        public string $key,
        public string $title,
        public ?LibraryType $type,
        public string $serverType,
        public ?string $uuid = null,
    ) {}

    public function supported(): bool
    {
        return $this->type !== null;
    }
}
