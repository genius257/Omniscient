<?php

namespace App\Contracts;

/**
 * The result of one reachability check against a server address.
 */
final readonly class ServerStatus
{
    public function __construct(
        public bool $online,
        public ?int $latencyMs = null,
        public ?string $error = null,
        public ?ServerIdentity $identity = null,
    ) {}

    public static function online(ServerIdentity $identity, ?int $latencyMs): self
    {
        return new self(true, $latencyMs, null, $identity);
    }

    public static function offline(string $error): self
    {
        return new self(false, null, $error);
    }

    /**
     * @return array{online: bool, latencyMs: int|null, error: string|null}
     */
    public function toArray(): array
    {
        return ['online' => $this->online, 'latencyMs' => $this->latencyMs, 'error' => $this->error];
    }
}
