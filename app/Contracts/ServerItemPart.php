<?php

namespace App\Contracts;

/**
 * One file of a version. `file` is the path on the server's disk; `size` is in bytes.
 */
final readonly class ServerItemPart
{
    public function __construct(
        public ?int $id = null,
        public ?string $file = null,
        public ?int $size = null,
        public ?string $container = null,
        public ?int $duration = null,
    ) {}
}
