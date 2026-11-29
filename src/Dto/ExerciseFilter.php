<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\ExerciseScope;
use App\Enum\ExerciseSort;
use App\Enum\Muscle;
use App\Enum\SortDirection;
use App\Util\BlankText;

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
}
