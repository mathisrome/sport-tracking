<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Columns that sort the exercise library (C5); the name in the viewer's language breaks ties.
 */
enum ExerciseSort: string implements SortColumn
{
    case Name = 'name';
    case PrimaryMuscle = 'muscle';
    case Scope = 'scope';

    public function defaultDirection(): SortDirection
    {
        return SortDirection::Asc;
    }
}
