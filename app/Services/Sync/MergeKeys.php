<?php

namespace App\Services\Sync;

use App\Contracts\ServerItem;
use App\Enums\MediaItemType;

/**
 * Keys that group the same title across servers (SPEC Q12).
 *
 * Movies, shows, artists and albums use their own IDs: "{type}:{provider}:{id}" with the first of tmdb, imdb,
 * tvdb, mbid, else "{type}:plex:{hex}" from a plex:// GUID. Seasons and episodes build on their show's key
 * (":s1", ":s1e2"), tracks on their album's key (":d1t3"). Items without IDs (unmatched) and children of such
 * items get no key, so they never merge.
 */
final class MergeKeys
{
    public const int MAX_LENGTH = 120;

    private const array PROVIDER_ORDER = ['tmdb', 'imdb', 'tvdb', 'mbid'];

    /**
     * The rating key of the item whose merge key this item's key builds on: the show of a season or episode,
     * the album of a track. Null for items keyed by their own IDs.
     */
    public static function parentKeyOf(ServerItem $item): ?string
    {
        return match ($item->type) {
            MediaItemType::Season, MediaItemType::Track => $item->parentKey,
            MediaItemType::Episode => $item->grandparentKey,
            default => null,
        };
    }

    /**
     * Whether other items' keys build on this type's keys: seasons and episodes on their show's, tracks on
     * their album's.
     */
    public static function isParentType(MediaItemType $type): bool
    {
        return $type === MediaItemType::Show || $type === MediaItemType::Album;
    }

    /**
     * @param  string|null  $parentMergeKey  the merge key of the item parentKeyOf() names
     */
    public static function for(ServerItem $item, ?string $parentMergeKey = null): ?string
    {
        return match ($item->type) {
            MediaItemType::Movie, MediaItemType::Show, MediaItemType::Artist, MediaItemType::Album => self::fit(self::own($item)),
            MediaItemType::Season, MediaItemType::Episode, MediaItemType::Track => self::child($item->type, $parentMergeKey, $item->index, $item->parentIndex),
        };
    }

    /**
     * The key of a season, episode or track from its show's or album's key and its own numbers (an episode's
     * parent index is its season, a track's its disc). Null for other types.
     */
    public static function child(MediaItemType $type, ?string $parentMergeKey, ?int $index, ?int $parentIndex): ?string
    {
        if ($parentMergeKey === null || $index === null) {
            return null;
        }

        return self::fit(match ($type) {
            MediaItemType::Season => "{$parentMergeKey}:s{$index}",
            MediaItemType::Episode => $parentIndex === null ? null : "{$parentMergeKey}:s{$parentIndex}e{$index}",
            MediaItemType::Track => $parentMergeKey.':d'.($parentIndex ?? 1)."t{$index}",
            default => null,
        });
    }

    private static function fit(?string $key): ?string
    {
        return $key !== null && strlen($key) <= self::MAX_LENGTH ? $key : null;
    }

    private static function own(ServerItem $item): ?string
    {
        foreach (self::PROVIDER_ORDER as $provider) {
            if (isset($item->externalIds[$provider])) {
                return "{$item->type->value}:{$provider}:{$item->externalIds[$provider]}";
            }
        }

        if ($item->guid !== null && preg_match('~^plex://[a-z]+/([0-9a-f]+)$~i', $item->guid, $matches) === 1) {
            return "{$item->type->value}:plex:".strtolower($matches[1]);
        }

        return null;
    }
}
