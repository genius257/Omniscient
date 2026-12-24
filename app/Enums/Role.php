<?php

namespace App\Enums;

/**
 * Roles of signed-in accounts. Visitors who are not signed in are guests and have no role.
 */
enum Role: string
{
    case User = 'user';
    case Admin = 'admin';
}
