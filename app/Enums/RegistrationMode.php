<?php

namespace App\Enums;

/**
 * Who may create an account on this install.
 */
enum RegistrationMode: string
{
    /** Anyone may register. */
    case Open = 'open';

    /** Registration needs a valid invite link. */
    case Invite = 'invite';

    /** No self-registration; admins create accounts. */
    case Closed = 'closed';
}
