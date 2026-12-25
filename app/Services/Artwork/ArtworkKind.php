<?php

namespace App\Services\Artwork;

use App\Models\MediaItem;

/**
 * Which image of an item to serve: its poster (`thumb`) or its background (`art`).
 */
enum ArtworkKind: string
{
    case Thumb = 'thumb';
    case Art = 'art';

    /**
     * Widths the cache stores, smallest first. Requested widths snap up to one of these, so each image has
     * at most a handful of cached sizes.
     *
     * @var list<int>
     */
    public const array WIDTHS = [160, 320, 640, 1280, 1920];

    /**
     * The width to fetch for a requested width (0 or less: none requested): the next step up, at most the
     * largest step.
     */
    public function width(int $requested): int
    {
        if ($requested < 1) {
            return match ($this) {
                self::Thumb => 320,
                self::Art => 1280,
            };
        }

        foreach (self::WIDTHS as $width) {
            if ($width >= $requested) {
                return $width;
            }
        }

        return max(self::WIDTHS);
    }

    /**
     * The box height for a width: posters are 2:3 (portrait), backgrounds 16:9.
     */
    public function height(int $width): int
    {
        return match ($this) {
            self::Thumb => intdiv($width * 3, 2),
            self::Art => intdiv($width * 9, 16),
        };
    }

    /**
     * The item's server path for this image, or null when it has none.
     */
    public function pathOf(MediaItem $item): ?string
    {
        $path = match ($this) {
            self::Thumb => $item->thumb,
            self::Art => $item->art,
        };

        return $path === null || $path === '' ? null : $path;
    }
}
