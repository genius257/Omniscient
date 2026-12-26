<?php

namespace App\Services\ItemPage;

use App\Enums\MediaItemType;
use App\Models\MediaItem;
use App\Services\Catalog\CatalogState;
use App\Services\Catalog\Filters\ChannelsFilter;
use App\Services\Catalog\Filters\HdrFilter;
use App\Services\Catalog\Filters\ResolutionFilter;

/**
 * Item page text that opens the item's own library tab with one filter set (two for the audio pill), for
 * example the pill "1080p" -> `/libraries/3/movies?resolution[]=1080` with the tooltip "Movies in 1080p".
 * Each value links only from the item types whose tab has that filter (seasons have no tab, so nothing on
 * their pages links) and only when the filter accepts the stored value; anything else is plain text.
 *
 * @phpstan-type HeroText array{label: string, href: string|null, tooltip: string|null}
 */
final readonly class FilterLinks
{
    /**
     * How a person filter reads in a tooltip: "Movies with ...", "Episodes directed by ...".
     */
    private const array PEOPLE = ['actor' => 'with', 'director' => 'directed by', 'writer' => 'written by'];

    /**
     * The longest value an option filter accepts.
     */
    private const int MAX_VALUE_LENGTH = 255;

    /**
     * @param  list<string>  $filters  the filters of the item's tab that its page links to
     */
    private function __construct(private MediaItemType $type, private string $tab, private array $filters) {}

    public static function for(MediaItem $item): self
    {
        $filters = self::linkedFilters($item->type);
        $tab = $filters === [] ? '' : route('libraries.show', ['library' => $item->library_id, 'tab' => $item->type->tabSlug()], false);

        return new self($item->type, $tab, $filters);
    }

    /**
     * Text that never links; null when there is none.
     *
     * @return HeroText|null
     */
    public static function plain(?string $label): ?array
    {
        return $label === null || $label === '' ? null : ['label' => $label, 'href' => null, 'tooltip' => null];
    }

    /**
     * @return HeroText|null
     */
    public function year(?int $year): ?array
    {
        if ($year === null) {
            return null;
        }

        $label = (string) $year;

        return $this->offers('year', $label)
            ? $this->link($label, ['year_min' => $label, 'year_max' => $label], "from {$label}")
            : self::plain($label);
    }

    /**
     * @return HeroText|null
     */
    public function contentRating(?string $rating): ?array
    {
        return $this->option('content_rating', $rating, $rating, 'rated');
    }

    /**
     * @return HeroText|null
     */
    public function genre(string $genre): ?array
    {
        return $this->option('genre', $genre, $genre, 'in');
    }

    /**
     * The studio, or an album's record label.
     *
     * @return HeroText|null
     */
    public function studio(?string $studio): ?array
    {
        return $this->option('studio', $studio, $studio, 'from');
    }

    /**
     * @param  string|null  $resolution  the stored value, for example "1080"
     * @return HeroText|null
     */
    public function resolution(?string $resolution): ?array
    {
        return $this->option('resolution', Formats::resolution($resolution), $resolution, 'in');
    }

    /**
     * @param  string|null  $hdr  the stored value, for example "dolby_vision"
     * @return HeroText|null
     */
    public function hdr(?string $hdr): ?array
    {
        return $this->option('hdr', Formats::hdr($hdr), $hdr, 'in');
    }

    /**
     * A track's format ("MP3"), named with its profile when that changes the label ("DTS-HD MA").
     *
     * @param  string|null  $codec  the stored value, for example "mp3"
     * @return HeroText|null
     */
    public function format(?string $codec, ?string $profile = null): ?array
    {
        return $this->option('audio_codec', Formats::codec($codec, $profile), $codec, 'in');
    }

    /**
     * The audio pill ("TrueHD Atmos 7.1"), linked to the stored codec and channel count it describes. A part
     * the filters would not accept is left out; the tooltip names what the link filters by ("Movies with
     * TrueHD 7.1 audio").
     *
     * @return HeroText|null
     */
    public function audio(?string $label, ?string $codec, ?int $channels): ?array
    {
        if ($label === null || $label === '') {
            return null;
        }

        $parameters = [];
        $described = [];

        if ($codec !== null && $this->offers('audio_codec', $codec)) {
            $parameters['audio_codec'] = [$codec];
            $described[] = Formats::codec($codec);
        }

        if ($channels !== null && $this->offers('channels', (string) $channels)) {
            $parameters['channels'] = [(string) $channels];
            $described[] = Formats::channels($channels);
        }

        return $parameters === []
            ? self::plain($label)
            : $this->link($label, $parameters, 'with '.implode(' ', Formats::present($described)).' audio');
    }

    /**
     * A cast or crew member.
     *
     * @param  'actor'|'director'|'writer'  $kind
     * @return HeroText|null
     */
    public function person(string $kind, string $name): ?array
    {
        return $this->option($kind, $name, $name, self::PEOPLE[$kind]);
    }

    /**
     * The filters (by URL key) of each item type's tab that its page links to.
     *
     * @return list<string>
     */
    private static function linkedFilters(MediaItemType $type): array
    {
        return match ($type) {
            MediaItemType::Movie => ['year', 'content_rating', 'genre', 'studio', 'resolution', 'hdr', 'audio_codec', 'channels', 'actor', 'director', 'writer'],
            MediaItemType::Show => ['year', 'content_rating', 'genre', 'studio', 'actor'],
            MediaItemType::Episode => ['resolution', 'hdr', 'audio_codec', 'channels', 'actor', 'director', 'writer'],
            MediaItemType::Artist => ['genre'],
            MediaItemType::Album => ['year', 'genre', 'studio'],
            MediaItemType::Track => ['audio_codec'],
            MediaItemType::Season => [],
        };
    }

    /**
     * A one-value option filter link ("Movies rated R"), else plain text.
     *
     * @return HeroText|null
     */
    private function option(string $filter, ?string $label, ?string $value, string $preposition): ?array
    {
        if ($label === null || $label === '') {
            return null;
        }

        return $value !== null && $this->offers($filter, $value)
            ? $this->link($label, [$filter => [$value]], "{$preposition} {$label}")
            : self::plain($label);
    }

    /**
     * Whether the item's tab has the filter and the filter accepts the value. Resolution, HDR and channels
     * accept only known values; the others any non-empty value up to the option filters' length limit.
     */
    private function offers(string $filter, string $value): bool
    {
        if (! in_array($filter, $this->filters, true)) {
            return false;
        }

        $known = match ($filter) {
            'resolution' => new ResolutionFilter,
            'hdr' => new HdrFilter,
            'channels' => new ChannelsFilter,
            default => null,
        };

        return $known === null
            ? $value !== '' && mb_strlen($value) <= self::MAX_VALUE_LENGTH
            : $known->parse([$filter => [$value]]) !== null;
    }

    /**
     * @param  array<string, string|list<string>>  $parameters
     * @return HeroText
     */
    private function link(string $label, array $parameters, string $description): array
    {
        return [
            'label' => $label,
            'href' => $this->tab.'?'.CatalogState::queryString($parameters),
            'tooltip' => ucfirst($this->type->pluralLabel()).' '.$description,
        ];
    }
}
