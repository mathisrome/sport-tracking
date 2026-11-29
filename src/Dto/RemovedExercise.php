<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Prescription;

/**
 * An exercise just removed from a program day, kept to undo the removal (ProgramEditor::restoreExercise()):
 * its library exercise, its position (letter) and its prescription (Prescription::toArray()).
 *
 * Held by ProgramDayExercises as a non-writable LiveProp: signed, so the browser cannot alter it.
 *
 * @phpstan-import-type PrescriptionValues from Prescription
 */
final readonly class RemovedExercise
{
    /**
     * @param PrescriptionValues $prescription
     */
    public function __construct(
        public int $exerciseId,
        public int $position,
        public array $prescription,
    ) {
    }
}
