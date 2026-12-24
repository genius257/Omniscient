<?php

namespace App\Support;

/**
 * Whether this install can send email. Many self-hosted installs have no mail server.
 */
class Mail
{
    public static function isConfigured(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array'], true);
    }
}
