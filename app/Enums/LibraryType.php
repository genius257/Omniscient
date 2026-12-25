<?php

namespace App\Enums;

/**
 * Library kinds Omniscient indexes. Other kinds (for example photo libraries) are not linked.
 */
enum LibraryType: string
{
    case Movie = 'movie';
    case Show = 'show';
    case Music = 'music';

    public function label(): string
    {
        return match ($this) {
            self::Movie => 'Movies',
            self::Show => 'TV shows',
            self::Music => 'Music',
        };
    }
}
