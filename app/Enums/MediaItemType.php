<?php

namespace App\Enums;

/**
 * Kinds of indexed item. Values match Plex's `type` strings; `plexTypeNumber()` is the number its list
 * endpoints take as the `type` filter.
 */
enum MediaItemType: string
{
    case Movie = 'movie';
    case Show = 'show';
    case Season = 'season';
    case Episode = 'episode';
    case Artist = 'artist';
    case Album = 'album';
    case Track = 'track';

    public function plexTypeNumber(): int
    {
        return match ($this) {
            self::Movie => 1,
            self::Show => 2,
            self::Season => 3,
            self::Episode => 4,
            self::Artist => 8,
            self::Album => 9,
            self::Track => 10,
        };
    }

    /**
     * Plural name for counts and progress, e.g. "Episodes".
     */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Movie => 'Movies',
            self::Show => 'Shows',
            self::Season => 'Seasons',
            self::Episode => 'Episodes',
            self::Artist => 'Artists',
            self::Album => 'Albums',
            self::Track => 'Tracks',
        };
    }

    /**
     * Whether a sync reads each new or changed item's full details: fields, external IDs and every tag (lists
     * may carry only some), plus versions, parts and streams for movies and episodes. Seasons and tracks
     * keep what their lists give; tracks get their versions and parts from the list.
     */
    public function readsDetails(): bool
    {
        return ! in_array($this, [self::Season, self::Track], true);
    }

    /**
     * Whether items of this type have files (versions with parts).
     */
    public function hasFiles(): bool
    {
        return in_array($this, [self::Movie, self::Episode, self::Track], true);
    }

    /**
     * The URL slug of this type's library tab, e.g. "episodes" in `/libraries/3/episodes`.
     */
    public function tabSlug(): string
    {
        return strtolower($this->pluralLabel());
    }

    public static function fromTabSlug(string $slug): ?self
    {
        foreach (self::cases() as $type) {
            if ($type->tabSlug() === $slug) {
                return $type;
            }
        }

        return null;
    }

    /**
     * The tabs a library page shows, in order; the first is the default (SPEC Q33 decisions: TV [Shows]
     * [Episodes], Music [Artists] [Albums] [Tracks]). Seasons are reached through their show.
     *
     * @return list<self>
     */
    public static function tabsFor(LibraryType $type): array
    {
        return match ($type) {
            LibraryType::Movie => [self::Movie],
            LibraryType::Show => [self::Show, self::Episode],
            LibraryType::Music => [self::Artist, self::Album, self::Track],
        };
    }

    /**
     * The item types a library of the given type holds, parents before children (the order a sync lists them in).
     *
     * @return list<self>
     */
    public static function forLibrary(LibraryType $type): array
    {
        return match ($type) {
            LibraryType::Movie => [self::Movie],
            LibraryType::Show => [self::Show, self::Season, self::Episode],
            LibraryType::Music => [self::Artist, self::Album, self::Track],
        };
    }
}
