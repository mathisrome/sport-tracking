<?php

declare(strict_types=1);

namespace App\Dto;

use App\Enum\Muscle;

/**
 * A library exercise offered when adding one to a program day (C3), named in the viewer's language.
 */
final readonly class ExerciseOption
{
    public function __construct(
        public int $id,
        public string $name,
        public Muscle $primaryMuscle,
    ) {
    }
}
