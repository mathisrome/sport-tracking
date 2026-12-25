<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Order of a sorted list column (?direction=asc|desc). PHP's own \SortDirection, which Doctrine sorts
 * with, has no value to put in the URL: see forQuery().
 */
enum SortDirection: string
{
    case Asc = 'asc';
    case Desc = 'desc';

    public function opposite(): self
    {
        return self::Asc === $this ? self::Desc : self::Asc;
    }

    /**
     * The same order for a Doctrine query, where a string is deprecated.
     */
    public function forQuery(): \SortDirection
    {
        return self::Asc === $this ? \SortDirection::Ascending : \SortDirection::Descending;
    }

    /**
     * The direction after a click on $clicked: the opposite one on the column already sorted, else
     * the column's own default (names A→Z, dates newest first).
     */
    public static function afterClick(SortColumn $current, self $direction, SortColumn $clicked): self
    {
        return $clicked === $current ? $direction->opposite() : $clicked->defaultDirection();
    }
}
