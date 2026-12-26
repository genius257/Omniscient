<?php

namespace App\Services\ItemPage;

use App\Models\MediaItem;
use App\Models\MediaItemPerson;

/**
 * Cast (actors with the characters they play, at most 40) and crew (directors, then writers), in the server's
 * order, each with initials for the avatar and the URL of their photo in the artwork cache (null without one).
 * People link to the item's library tab filtered by them when that tab has their filter (`FilterLinks`).
 *
 * @phpstan-type CastMember array{name: string, role: string|null, initials: string, photoUrl: string|null, href: string|null, tooltip: string|null}
 * @phpstan-type CrewMember array{name: string, job: string, initials: string, photoUrl: string|null, href: string|null, tooltip: string|null}
 * @phpstan-type People array{cast: list<CastMember>, crew: list<CrewMember>}
 */
final class PeoplePresenter
{
    private const int MAX_CAST = 40;

    private const array JOBS = ['director' => 'Director', 'writer' => 'Writer'];

    /**
     * @return People
     */
    public function present(MediaItem $item): array
    {
        $people = $item->people;
        $links = FilterLinks::for($item);

        $cast = $people->where('kind', 'actor')->take(self::MAX_CAST)->map(fn (MediaItemPerson $person): array => [
            'name' => $person->name,
            'role' => $person->role,
            'initials' => Formats::initials($person->name),
            'photoUrl' => $person->photoUrl(),
            ...$this->link($links->person('actor', $person->name)),
        ]);

        $crew = [];

        foreach (self::JOBS as $kind => $job) {
            foreach ($people->where('kind', $kind) as $person) {
                $crew[] = [
                    'name' => $person->name,
                    'job' => $job,
                    'initials' => Formats::initials($person->name),
                    'photoUrl' => $person->photoUrl(),
                    ...$this->link($links->person($kind, $person->name)),
                ];
            }
        }

        return ['cast' => array_values($cast->all()), 'crew' => $crew];
    }

    /**
     * @param  array{label: string, href: string|null, tooltip: string|null}|null  $text
     * @return array{href: string|null, tooltip: string|null}
     */
    private function link(?array $text): array
    {
        return ['href' => $text['href'] ?? null, 'tooltip' => $text['tooltip'] ?? null];
    }
}
