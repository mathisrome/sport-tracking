<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ProgramSort;
use App\Enum\ProgramStatus;
use App\Enum\SortDirection;
use App\Util\BlankText;
use App\Util\ListQuery;

/**
 * Filters and order of the program list, from the props of App\Twig\Components\ProgramList. A null
 * status means "all".
 */
final readonly class ProgramFilter
{
    public function __construct(
        public ?string $q = null,
        public ?ProgramStatus $status = null,
        public ProgramSort $sort = ProgramSort::StartDate,
        public SortDirection $direction = SortDirection::Desc,
    ) {
    }

    /** A search or a status hides programs: "no match" instead of "no program yet". */
    public function isFiltered(): bool
    {
        return null !== $this->search() || $this->status instanceof ProgramStatus;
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

        return ListQuery::of(['q' => $this->search(), 'status' => $this->status?->value], $this->sort, $this->direction, $default->sort, $default->direction);
    }
}
