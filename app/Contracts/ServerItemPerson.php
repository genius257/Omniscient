<?php

namespace App\Contracts;

/**
 * One person in an item's cast or crew: an actor (with the character they play in `role`), a director or a
 * writer. `thumb` is the server's photo URL for them.
 */
final readonly class ServerItemPerson
{
    public const string ACTOR = 'actor';

    public const string DIRECTOR = 'director';

    public const string WRITER = 'writer';

    /**
     * @param  self::ACTOR|self::DIRECTOR|self::WRITER  $kind
     */
    public function __construct(
        public string $kind,
        public string $name,
        public ?string $role = null,
        public ?string $thumb = null,
    ) {}
}
