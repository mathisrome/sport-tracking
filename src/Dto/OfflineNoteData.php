<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\SessionExercise;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An exercise's note that was being typed when the network went, as assets/offline_sets.js sends it.
 */
final readonly class OfflineNoteData
{
    public function __construct(
        public int $exercise,
        #[Assert\Length(max: SessionExercise::NOTE_MAX_LENGTH)]
        public string $note,
    ) {
    }
}
