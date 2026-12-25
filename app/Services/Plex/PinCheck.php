<?php

namespace App\Services\Plex;

/**
 * The outcome of one plex.tv PIN poll. Anything that is not a token or a rate limit counts as
 * "still waiting": plex.tv answers 404 now and then for valid PINs, so expiry is decided by expiresAt.
 */
final readonly class PinCheck
{
    private function __construct(
        public ?string $authToken,
        public ?int $retryAfterSeconds,
    ) {}

    public static function authorized(string $token): self
    {
        return new self($token, null);
    }

    public static function waiting(): self
    {
        return new self(null, null);
    }

    public static function rateLimited(int $retryAfterSeconds): self
    {
        return new self(null, $retryAfterSeconds);
    }

    public function isAuthorized(): bool
    {
        return $this->authToken !== null;
    }

    public function isRateLimited(): bool
    {
        return $this->retryAfterSeconds !== null;
    }
}
