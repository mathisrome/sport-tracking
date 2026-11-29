<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Columns that sort the admin's user list (§6.4); the email breaks ties. Not the role: it sits in a
 * JSON column DQL cannot order by.
 */
enum UserSort: string implements SortColumn
{
    case Name = 'name';
    case Email = 'email';
    case Status = 'status';

    public function defaultDirection(): SortDirection
    {
        return SortDirection::Asc;
    }
}
