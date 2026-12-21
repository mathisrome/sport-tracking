<?php

declare(strict_types=1);

namespace App\Util;

use App\Enum\SortColumn;
use App\Enum\SortDirection;

/**
 * The URL query of a filtered list (?q=&…&sort=&direction=), as its filter DTO's toQuery() gives it to
 * the forms and actions opened from the list, so they come back to it as it was (docs/ux-guidelines.md,
 * §3). Read back by App\ValueResolver\ListQueryValueResolver into the same DTO.
 */
final class ListQuery
{
    /**
     * Empty filters (null) are left out. The order goes as a pair, and only when it isn't the list's
     * default one: the list reads ?sort= through its sort() action, which resets the direction to the
     * column's own unless ?direction= follows.
     *
     * @param array<string, string|null> $filters
     *
     * @return array<string, string>
     */
    public static function of(array $filters, SortColumn $sort, SortDirection $direction, SortColumn $defaultSort, SortDirection $defaultDirection): array
    {
        if ($sort !== $defaultSort || $direction !== $defaultDirection) {
            $filters['sort'] = (string) $sort->value;
            $filters['direction'] = $direction->value;
        }

        return array_filter($filters, static fn (?string $value): bool => null !== $value);
    }
}
