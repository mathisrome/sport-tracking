<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProgramExerciseRepository;
use App\Util\ExerciseLetter;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * An exercise prescribed on a program day (§5.4): its order (letter A, B… computed from the
 * position) and its prescription.
 *
 * A library exercise in use cannot be deleted (C5): reported to ExerciseUsage by
 * ProgramExerciseRepository and, as a last resort, refused by the database (NO ACTION). Deleting a
 * coach cascades both to their own programs and to their private exercises: MariaDB gets through it
 * (ProgramTest::testDeletingTheAthleteDeletesTheirPrograms). The programs they wrote for others are
 * kept, and AccountEraser first gives those athletes a copy of the private exercises they use.
 *
 * The position is unique within the day, kept by ProgramDay, which renumbers its exercises:
 * MariaDB checks a unique index row by row, so a reorder in one flush would collide.
 */
#[ORM\Entity(repositoryClass: ProgramExerciseRepository::class)]
#[ORM\Index(name: 'IDX_PROGRAM_EXERCISE_POSITION', fields: ['day', 'position'])]
class ProgramExercise
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'exercises')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ProgramDay $day;

    /** Eager: every row shows its name, loaded with the day's exercises instead of one query each. */
    #[ORM\ManyToOne(fetch: 'EAGER')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Exercise $exercise;

    /** 1 = A, 2 = B… */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Positive]
    private int $position;

    #[ORM\Embedded(class: Prescription::class, columnPrefix: 'prescription_')]
    #[Assert\Valid]
    private Prescription $prescription;

    /**
     * Use ProgramDay::addExercise(), which picks the position. Without $prescription, the default one for
     * the exercise's primary muscle.
     */
    public function __construct(ProgramDay $day, Exercise $exercise, int $position, ?Prescription $prescription = null)
    {
        $this->day = $day;
        $this->exercise = $exercise;
        $this->position = $position;
        $this->prescription = $prescription ?? new Prescription($exercise->getPrimaryMuscle());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDay(): ProgramDay
    {
        return $this->day;
    }

    public function getExercise(): Exercise
    {
        return $this->exercise;
    }

    public function setExercise(Exercise $exercise): static
    {
        $this->exercise = $exercise;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    /**
     * A, B… Z, then AA, AB… like spreadsheet columns.
     */
    public function getLetter(): string
    {
        return ExerciseLetter::fromPosition($this->position);
    }

    public function getPrescription(): Prescription
    {
        return $this->prescription;
    }

    /**
     * The same exercise and prescription, at the same position of $day (which adds it).
     */
    public function copyTo(ProgramDay $day): self
    {
        $copy = new self($day, $this->exercise, $this->position);
        $copy->prescription = clone $this->prescription;

        return $copy;
    }
}
