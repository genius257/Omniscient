<?php

namespace App\Contracts;

use RuntimeException;

/**
 * A media server could not be read. The message is a short reason that can be shown to an admin.
 */
class MediaServerException extends RuntimeException
{
    public function __construct(string $reason, public readonly bool $unauthorized = false)
    {
        parent::__construct($reason);
    }

    public static function unauthorized(string $reason): self
    {
        return new self($reason, unauthorized: true);
    }
}
