<?php

declare(strict_types=1);

namespace App\Util;

/**
 * The letter of an exercise in its day, from its position: A, B… Z, then AA, AB… like spreadsheet
 * columns. Shared by the program (ProgramExercise) and the session (SessionExercise).
 */
final class ExerciseLetter
{
    public static function fromPosition(int $position): string
    {
        $letter = '';
        for ($n = $position; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = \chr(65 + ($n - 1) % 26).$letter;
        }

        return $letter;
    }
}
