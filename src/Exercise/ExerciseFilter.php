<?php

declare(strict_types=1);

namespace App\Exercise;

use App\Enum\ExerciseScope;
use App\Enum\Muscle;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Filters of the exercise library table (C5), bound from the query string. An empty or unknown
 * muscle / scope means "all" (the "all" option of a GET form submits an empty value).
 */
final readonly class ExerciseFilter
{
    public function __construct(
        #[Assert\Length(max: 100)]
        public ?string $q = null,
        public ?Muscle $muscle = null,
        public ?ExerciseScope $scope = null,
    ) {
    }

    /**
     * The trimmed search text, null when empty.
     */
    public function search(): ?string
    {
        $q = trim((string) $this->q);

        return '' === $q ? null : $q;
    }
}
