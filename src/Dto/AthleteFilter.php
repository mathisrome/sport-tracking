<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\AthleteSort;
use App\Enum\SortDirection;
use App\Util\BlankText;
use App\Util\ListQuery;

/**
 * Search and order of the coach's athletes (C6), from the props of App\Twig\Components\AthleteList.
 */
final readonly class AthleteFilter
{
    public function __construct(
        public ?string $q = null,
        public AthleteSort $sort = AthleteSort::Name,
        public SortDirection $direction = SortDirection::Asc,
    ) {
    }

    /** A search hides athletes: "no match" instead of "no athlete yet". */
    public function isFiltered(): bool
    {
        return null !== $this->search();
    }

    /**
     * The trimmed search text, null when empty.
     */
    public function search(): ?string
    {
        return BlankText::toNull($this->q);
    }

    /**
     * The filters and order as the list's URL query (App\Util\ListQuery), for the forms and actions opened
     * from the list. Read back by App\ValueResolver\ListQueryValueResolver.
     *
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        $default = new self();

        return ListQuery::of(['q' => $this->search()], $this->sort, $this->direction, $default->sort, $default->direction);
    }
}
