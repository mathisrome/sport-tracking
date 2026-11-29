<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * A column a list can be sorted by (?sort=…), implemented by each list's sort enum.
 */
interface SortColumn extends \BackedEnum
{
    /** The direction of a first click on the column. */
    public function defaultDirection(): SortDirection;
}
