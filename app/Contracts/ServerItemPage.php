<?php

namespace App\Contracts;

/**
 * One page of a library listing. `received` counts every entry in the response (also ones that could not be
 * read), so the next page starts at offset + received; `total` is null when the server did not say.
 */
final readonly class ServerItemPage
{
    /**
     * @param  list<ServerItem>  $items
     */
    public function __construct(
        public array $items,
        public int $received,
        public ?int $total,
    ) {}
}
