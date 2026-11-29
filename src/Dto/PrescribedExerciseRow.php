<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Prescription;
use App\Enum\SetTechnique;
use App\Util\RestDuration;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * One row of a program day's exercise list (C3): its letter, the exercise named in the viewer's
 * language, and its prescription summed up ("3 × 6–8", "2 min").
 */
final readonly class PrescribedExerciseRow
{
    public function __construct(
        public int $id,
        public string $letter,
        public string $name,
        public Prescription $prescription,
    ) {
    }

    /**
     * "3 × 6–8", "3 × 10" or "3 × AMRAP".
     */
    public function volume(): TranslatableMessage
    {
        $p = $this->prescription;

        return match (true) {
            $p->isAmrap() => new TranslatableMessage('program.exercise.sets_amrap', ['%sets%' => $p->getSets()]),
            null !== $p->getRepsMax() => new TranslatableMessage('program.exercise.sets_reps_range', ['%sets%' => $p->getSets(), '%min%' => $p->getRepsMin(), '%max%' => $p->getRepsMax()]),
            default => new TranslatableMessage('program.exercise.sets_reps', ['%sets%' => $p->getSets(), '%reps%' => $p->getRepsMin()]),
        };
    }

    public function rest(): TranslatableMessage
    {
        return RestDuration::label($this->prescription->getRestSeconds());
    }

    /**
     * The technique, unless it is plain straight sets (the default, not worth a badge).
     */
    public function technique(): ?SetTechnique
    {
        $technique = $this->prescription->getTechnique();

        return SetTechnique::StraightSet === $technique ? null : $technique;
    }
}
