<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Columns that sort the coach's athletes (C6); the name breaks ties.
 */
enum AthleteSort: string implements SortColumn
{
    case Name = 'name';
    case Email = 'email';
    case Since = 'since';

    public function defaultDirection(): SortDirection
    {
        return self::Since === $this ? SortDirection::Desc : SortDirection::Asc;
    }
}
