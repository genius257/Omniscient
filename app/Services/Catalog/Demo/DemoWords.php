<?php

namespace App\Services\Catalog\Demo;

use Random\Randomizer;

/**
 * Word lists and pickers for the demo catalog. Every title, name and place is made up from these words, so
 * the demo never carries real titles or people.
 */
final class DemoWords
{
    public const array ADJECTIVES = [
        'Silent', 'Crimson', 'Hollow', 'Velvet', 'Distant', 'Broken', 'Golden', 'Paper', 'Iron', 'Midnight',
        'Northern', 'Quiet', 'Wandering', 'Hidden', 'Burning', 'Frozen', 'Glass', 'Copper', 'Amber', 'Restless',
        'Fading', 'Electric', 'Gentle', 'Painted', 'Lonely', 'Secret', 'Endless', 'Bitter', 'Bright', 'Wild',
        'Silver', 'Scarlet', 'Pale', 'Ashen', 'Cobalt', 'Saffron', 'Tidal', 'Woven', 'Sunken', 'Patient',
        'Clockwork', 'Feathered', 'Marble', 'Velour', 'Thistle', 'Lumen', 'Brass', 'Indigo', 'Juniper', 'Moss',
    ];

    public const array NOUNS = [
        'Harbor', 'Atlas', 'Orchard', 'Signal', 'Lantern', 'Meridian', 'Compass', 'Garden', 'Archive', 'Horizon',
        'Ember', 'Tide', 'Raven', 'Station', 'Machine', 'Kingdom', 'Mirror', 'Voyage', 'Cartographer', 'Lighthouse',
        'Parade', 'Comet', 'Monsoon', 'Labyrinth', 'Pavilion', 'Quarry', 'Citadel', 'Canyon', 'Frontier', 'Sparrow',
        'Engine', 'Tower', 'Theory', 'Requiem', 'Carousel', 'Bridge', 'Island', 'Winter', 'Ballad', 'Orbit',
        'Kite', 'Furnace', 'Ledger', 'Gallery', 'Cathedral', 'Ferry', 'Almanac', 'Meadow', 'Beacon', 'Spindle',
    ];

    public const array PLACES = [
        'Brindlemoor', 'Cindervale', 'Dawnreach', 'Embervale', 'Fallowmere', 'Glimmerholt', 'Hollowfen', 'Ivoryport',
        'Junipercross', 'Kestrelwick', 'Larkspur Hollow', 'Mossbank Reach', 'Quillhaven', 'Rookspire', 'Saltmarrow',
        'Thornwick Bay', 'Umberfield', 'Vellichor', 'Wrenmouth', 'Yarrowdeep',
    ];

    public const array FIRST_NAMES = [
        'Aldous', 'Brielle', 'Caspian', 'Delphine', 'Ezra', 'Fenna', 'Gideon', 'Halvard', 'Isolde', 'Jasper',
        'Kestrel', 'Liesl', 'Marlowe', 'Nerys', 'Orrin', 'Perpetua', 'Quentin', 'Rosalind', 'Soren', 'Tamsin',
        'Ulric', 'Vesper', 'Wilhelmina', 'Xavi', 'Yselda', 'Zephyr', 'Anouk', 'Bastian', 'Corisande', 'Dorian',
    ];

    public const array LAST_NAMES = [
        'Ashcombe', 'Blackwood-Finch', 'Carraway', 'Dunmore', 'Everhart', 'Fairweather', 'Greenhalgh', 'Holloway',
        'Ingleby', 'Jessamine', 'Kittering', 'Lockridge', 'Marchbanks', 'Northcott', 'Oakenshaw', 'Pembridge-Vane',
        'Quarrington', 'Ravenscroft', 'Starling', 'Thistlewood', 'Underhill', 'Vanstone', 'Whitlock', 'Yellowlees',
    ];

    public const array MOVIE_GENRES = ['Drama', 'Comedy', 'Thriller', 'Science Fiction', 'Fantasy', 'Horror', 'Romance', 'Mystery', 'Animation', 'Documentary', 'Adventure', 'Crime', 'Family', 'War', 'Western', 'Musical'];

    public const array TV_GENRES = ['Drama', 'Comedy', 'Crime', 'Mystery', 'Science Fiction', 'Animation', 'Documentary', 'Reality', 'Fantasy', 'Thriller', 'Children'];

    public const array MUSIC_GENRES = ['Rock', 'Pop', 'Electronic', 'Jazz', 'Classical', 'Folk', 'Hip-Hop', 'Ambient', 'Metal', 'Soul', 'Country', 'Soundtrack'];

    public const array MUSIC_STYLES = [
        'Synthpop', 'Dream Pop', 'Shoegaze', 'Post-Rock', 'Indie Folk', 'Trip Hop', 'Chillwave', 'Art Rock',
        'Neo-Soul', 'Downtempo', 'Krautrock', 'Baroque Pop', 'Hard Bop', 'Minimalism', 'Lo-Fi',
    ];

    public const array MOODS = [
        'Wistful', 'Atmospheric', 'Warm', 'Brooding', 'Playful', 'Euphoric', 'Melancholy', 'Reflective',
        'Energetic', 'Dreamy', 'Tense', 'Gentle', 'Hopeful', 'Bittersweet',
    ];

    public const array COUNTRIES = ['Sweden', 'Denmark', 'Norway', 'Iceland', 'United Kingdom', 'Japan', 'Canada', 'Germany', 'France', 'Australia'];

    public const array STUDIOS = ['Lanternlight Pictures', 'Northwind Films', 'Copperfield Studios', 'Glasshouse Media', 'Meridian Arc', 'Paper Crane Productions'];

    public const array NETWORKS = ['Channel Ember', 'Harborline', 'Velvet Network', 'Tidewater TV', 'Atlas One'];

    public const array LABELS = ['Moss Records', 'Saltmarrow Sound', 'Indigo Tape Co.', 'Glimmer Audio', 'Brass Kite Recordings'];

    public const array SENTENCES = [
        'A {adjective} {noun} changes everything for the people of {place}.',
        'Nobody in {place} expected the {noun} to come back.',
        'Two strangers follow a {adjective} {noun} across the country.',
        'An old {noun} keeps a secret that a young archivist must uncover.',
        'When the {noun} goes dark, a family has one winter to set things right.',
        'A {adjective} comedy about a {noun}, a wedding and a very long weekend.',
    ];

    public function __construct(private readonly Randomizer $random) {}

    /**
     * @template T
     *
     * @param  non-empty-array<array-key, T>  $values
     * @return T
     */
    public function pick(array $values): mixed
    {
        return $values[$this->random->pickArrayKeys($values, 1)[0]];
    }

    /**
     * Distinct values, between $min and $max of them.
     *
     * @param  list<string>  $values
     * @return list<string>
     */
    public function some(array $values, int $min, int $max): array
    {
        $count = min(count($values), $this->int($min, $max));

        return array_slice($this->random->shuffleArray($values), 0, $count);
    }

    /**
     * A value by weight, for example ['4k' => 20, '1080' => 50].
     *
     * @param  array<array-key, int>  $weights
     */
    public function weighted(array $weights): string
    {
        $roll = $this->int(1, array_sum($weights));

        foreach ($weights as $value => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return (string) $value;
            }
        }

        return (string) array_key_last($weights);
    }

    public function int(int $min, int $max): int
    {
        return $this->random->getInt($min, $max);
    }

    public function chance(float $probability): bool
    {
        return $this->random->getFloat(0, 1) < $probability;
    }

    /**
     * @param  int<1, max>  $length
     */
    public function hex(int $length): string
    {
        return bin2hex($this->random->getBytes(intdiv($length + 1, 2)));
    }

    public function uuid(): string
    {
        $hex = $this->hex(32);

        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-4'.substr($hex, 13, 3).'-a'.substr($hex, 17, 3).'-'.substr($hex, 20, 12);
    }

    /**
     * A film or show title: mostly "The Silent Harbor"-like, sometimes with a place, a number, punctuation or a
     * lower-case first letter so the A-Z list and sorting meet every case.
     */
    public function title(): string
    {
        $adjective = $this->pick(self::ADJECTIVES);
        $noun = $this->pick(self::NOUNS);

        return match ($this->int(1, 20)) {
            1, 2, 3, 4, 5, 6 => "The {$adjective} {$noun}",
            7, 8, 9, 10 => "{$adjective} {$noun}",
            11, 12 => "{$noun} of ".$this->pick(self::PLACES),
            13 => "A {$noun} in ".$this->pick(self::PLACES),
            14 => $this->int(2, 99)." {$noun}s",
            15 => "...and the {$adjective} {$noun}",
            16 => strtolower($adjective).' '.strtolower($noun),
            17 => "{$adjective} {$noun} ".$this->pick(['II', 'III', 'IV']),
            18 => "{$noun}: ".$this->pick(self::PLACES),
            19 => "Élan of the {$noun}",
            default => "{$noun} & {$this->pick(self::NOUNS)}",
        };
    }

    /**
     * Plex-style sort title: a leading article moves out of the way; null when the title sorts as it is.
     */
    public static function sortTitle(string $title): ?string
    {
        foreach (['The ', 'A ', 'An '] as $article) {
            if (str_starts_with($title, $article)) {
                return substr($title, strlen($article));
            }
        }

        return null;
    }

    public function person(): string
    {
        return $this->pick(self::FIRST_NAMES).' '.$this->pick(self::LAST_NAMES);
    }

    public function band(): string
    {
        return match ($this->int(1, 4)) {
            1 => 'The '.$this->pick(self::ADJECTIVES).' '.$this->pick(self::NOUNS).'s',
            2 => $this->person(),
            3 => $this->pick(self::ADJECTIVES).' '.$this->pick(self::NOUNS),
            default => $this->pick(self::NOUNS).' '.$this->pick(['Collective', 'Ensemble', 'Quartet', 'Society', 'Club']),
        };
    }

    public function summary(): string
    {
        $sentence = fn (): string => str_replace(
            ['{adjective}', '{noun}', '{place}'],
            [strtolower($this->pick(self::ADJECTIVES)), strtolower($this->pick(self::NOUNS)), $this->pick(self::PLACES)],
            $this->pick(self::SENTENCES),
        );

        return $sentence().' '.$sentence();
    }
}
