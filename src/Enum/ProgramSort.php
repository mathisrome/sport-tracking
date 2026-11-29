<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Columns that sort the program list. Archived ("deleted") programs come last whatever the column.
 */
enum ProgramSort: string implements SortColumn
{
    case Name = 'name';
    case Athlete = 'athlete';
    case StartDate = 'start';

    public function defaultDirection(): SortDirection
    {
        return self::StartDate === $this ? SortDirection::Desc : SortDirection::Asc;
    }
}
