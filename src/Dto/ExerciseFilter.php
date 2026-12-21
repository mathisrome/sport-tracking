<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ExerciseScope;
use App\Enum\ExerciseSort;
use App\Enum\Muscle;
use App\Enum\SortDirection;
use App\Util\BlankText;
use App\Util\ListQuery;

/**
 * Filters and order of the exercise library table (C5), from the props of App\Twig\Components\ExerciseList.
 * A null muscle / scope means "all".
 */
final readonly class ExerciseFilter
{
    public function __construct(
        public ?string $q = null,
        public ?Muscle $muscle = null,
        public ?ExerciseScope $scope = null,
        public ExerciseSort $sort = ExerciseSort::Name,
        public SortDirection $direction = SortDirection::Asc,
    ) {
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

        return ListQuery::of(['q' => $this->search(), 'muscle' => $this->muscle?->value, 'scope' => $this->scope?->value], $this->sort, $this->direction, $default->sort, $default->direction);
    }
}
