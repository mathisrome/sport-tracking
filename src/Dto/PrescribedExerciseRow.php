<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\Prescription;
use App\Entity\SessionExercise;
use App\Enum\Locale;
use App\Enum\SetTechnique;
use App\Util\RestDuration;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * One row of a program day's exercise list (C3): its letter, the exercise named in the viewer's
 * language, its prescription summed up ("3 × 6–8", "2 min"), and its block (§5.6).
 */
final readonly class PrescribedExerciseRow
{
    /**
     * @param list<string>  $blockLetters   letters of its block ("B", "C"), empty for an exercise alone
     * @param ?int          $nextId         the following exercise, when it may join this one's block
     * @param ?string       $nextLetter     its letter, for "Group with C"
     * @param ?SetTechnique $blockTechnique the block technique its block's exercises share (Superset…), null for "Block"
     */
    public function __construct(
        public int $id,
        public string $letter,
        public string $name,
        public Prescription $prescription,
        public array $blockLetters = [],
        public ?int $nextId = null,
        public ?string $nextLetter = null,
        public ?SetTechnique $blockTechnique = null,
    ) {
    }

    /**
     * An exercise of a session, with the prescription copied at launch.
     */
    public static function ofSession(SessionExercise $exercise, Locale $locale): self
    {
        return new self((int) $exercise->getId(), $exercise->getLetter(), $exercise->getExercise()->getDisplayName($locale), $exercise->getPrescription());
    }

    public function inBlock(): bool
    {
        return [] !== $this->blockLetters;
    }

    /**
     * "B + C": the exercises of its block, performed in alternation.
     */
    public function block(): ?string
    {
        return $this->inBlock() ? implode(' + ', $this->blockLetters) : null;
    }

    public function startsBlock(): bool
    {
        return $this->inBlock() && $this->blockLetters[0] === $this->letter;
    }

    public function endsBlock(): bool
    {
        return $this->inBlock() && array_last($this->blockLetters) === $this->letter;
    }

    /**
     * "3 × 6–8", "3 × 10" or "3 × AMRAP", and "1 × 100 for time" when the sets are timed.
     */
    public function volume(): TranslatableMessage
    {
        $p = $this->prescription;

        $volume = match (true) {
            $p->isAmrap() => new TranslatableMessage('program.exercise.sets_amrap', ['%sets%' => $p->getSets()]),
            null !== $p->getRepsMax() => new TranslatableMessage('program.exercise.sets_reps_range', ['%sets%' => $p->getSets(), '%min%' => $p->getRepsMin(), '%max%' => $p->getRepsMax()]),
            default => new TranslatableMessage('program.exercise.sets_reps', ['%sets%' => $p->getSets(), '%reps%' => $p->getRepsMin()]),
        };

        return $p->isTimed() ? new TranslatableMessage('program.exercise.timed', ['%volume%' => $volume]) : $volume;
    }

    public function rest(): TranslatableMessage
    {
        return RestDuration::label($this->prescription->getRestSeconds());
    }

    /**
     * The technique, unless it is plain straight sets (the default, not worth a badge) or its block's type,
     * already shown in the block's header.
     */
    public function technique(): ?SetTechnique
    {
        $technique = $this->prescription->getTechnique();

        return SetTechnique::StraightSet === $technique || $this->blockTechnique === $technique ? null : $technique;
    }
}
