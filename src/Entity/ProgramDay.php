<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProgramDayRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A day of a program week (§5.3), e.g. "Full Body / Upper", with its ordered exercises (A, B, C…).
 *
 * Position 1–7, unique within the week: also a CHECK (CHK_PROGRAM_DAY_POSITION), declared in the
 * migration since the ORM mapping cannot express it.
 */
#[ORM\Entity(repositoryClass: ProgramDayRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_PROGRAM_DAY_POSITION', fields: ['week', 'position'])]
class ProgramDay
{
    public const string CHECK_POSITION = 'CHK_PROGRAM_DAY_POSITION';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'days')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ProgramWeek $week;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(min: 1, max: ProgramWeek::MAX_DAYS)]
    private int $position;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private string $name;

    /** ISO-8601 day of the week, 1 = Monday … 7 = Sunday. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 7)]
    private ?int $suggestedWeekday = null;

    /** @var Collection<int, ProgramExercise> Extra lazy: the remove-day dialog only counts them. */
    #[ORM\OneToMany(targetEntity: ProgramExercise::class, mappedBy: 'day', cascade: ['persist'], orphanRemoval: true, fetch: 'EXTRA_LAZY')]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Assert\Unique(
        message: 'program_day.exercise_position_taken',
        normalizer: static function (ProgramExercise $exercise): int { return $exercise->getPosition(); },
        errorPath: 'position',
    )]
    #[Assert\Valid]
    private Collection $exercises;

    /**
     * Use ProgramWeek::addDay(), which picks the position.
     */
    public function __construct(ProgramWeek $week, int $position, string $name)
    {
        $this->week = $week;
        $this->position = $position;
        $this->setName($name);
        $this->exercises = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWeek(): ProgramWeek
    {
        return $this->week;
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

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = trim($name);

        return $this;
    }

    public function getSuggestedWeekday(): ?int
    {
        return $this->suggestedWeekday;
    }

    public function setSuggestedWeekday(?int $suggestedWeekday): static
    {
        $this->suggestedWeekday = $suggestedWeekday;

        return $this;
    }

    /**
     * @return Collection<int, ProgramExercise>
     */
    public function getExercises(): Collection
    {
        return $this->exercises;
    }

    /**
     * Appends an exercise after the last one; its prescription targets the exercise's primary muscle.
     */
    public function addExercise(Exercise $exercise): ProgramExercise
    {
        $position = max([0, ...$this->exercises->map(static fn (ProgramExercise $e): int => $e->getPosition())]) + 1;

        $programExercise = new ProgramExercise($this, $exercise, $position);
        $this->exercises->add($programExercise);

        return $programExercise;
    }

    /**
     * Puts an exercise back at $position (1 = A), the following ones moving one letter down: undoing
     * a removal. A position past the end appends it.
     */
    public function insertExercise(Exercise $exercise, int $position, Prescription $prescription): ProgramExercise
    {
        $exercises = $this->getOrderedExercises();
        $position = max(1, min($position, \count($exercises) + 1));

        $programExercise = new ProgramExercise($this, $exercise, $position, $prescription);
        array_splice($exercises, $position - 1, 0, [$programExercise]);
        $this->exercises->add($programExercise);
        $this->renumberExercises($exercises);

        return $programExercise;
    }

    /**
     * A copy of this day, its prescribed exercises included, at $position of $week (which adds it).
     */
    public function copyTo(ProgramWeek $week, int $position): self
    {
        $copy = new self($week, $position, $this->name);
        $copy->suggestedWeekday = $this->suggestedWeekday;
        foreach ($this->exercises as $exercise) {
            $copy->exercises->add($exercise->copyTo($copy));
        }

        return $copy;
    }

    /**
     * Exercises in their order (the collection keeps its loading order when positions change in memory).
     *
     * @return list<ProgramExercise>
     */
    public function getOrderedExercises(): array
    {
        $exercises = $this->exercises->getValues();
        usort($exercises, static fn (ProgramExercise $a, ProgramExercise $b): int => $a->getPosition() <=> $b->getPosition());

        return $exercises;
    }

    /**
     * Removes the exercise and closes the gap it leaves: the next letters move up (C becomes B…).
     */
    public function removeExercise(ProgramExercise $exercise): static
    {
        $this->exercises->removeElement($exercise);
        $this->renumberExercises($this->getOrderedExercises());

        return $this;
    }

    /**
     * Puts the exercises in the given order (drag and drop) and recomputes their letters. Exercises of
     * this day left out keep their relative order, after the given ones; others are ignored.
     * Several positions change in one flush: UNIQ_PROGRAM_EXERCISE_POSITION is checked at commit.
     *
     * @param list<ProgramExercise> $order
     */
    public function reorderExercises(array $order): static
    {
        $order = array_values(array_filter($order, fn (ProgramExercise $exercise): bool => $this->exercises->contains($exercise)));
        $rest = array_filter($this->getOrderedExercises(), static fn (ProgramExercise $exercise): bool => !\in_array($exercise, $order, true));
        $this->renumberExercises([...$order, ...array_values($rest)]);

        return $this;
    }

    /**
     * Swaps the exercise with its neighbour, one place earlier (-1) or later (+1); nothing at either end.
     */
    public function moveExercise(ProgramExercise $exercise, int $offset): static
    {
        $exercises = $this->getOrderedExercises();
        $index = array_search($exercise, $exercises, true);
        $neighbour = false === $index || 0 === $offset ? null : ($exercises[$index + ($offset <=> 0)] ?? null);
        if (null === $neighbour) {
            return $this;
        }

        $position = $exercise->getPosition();
        $exercise->setPosition($neighbour->getPosition());
        $neighbour->setPosition($position);

        return $this;
    }

    /**
     * Positions 1, 2, 3… (letters A, B, C…) in the given order.
     *
     * @param list<ProgramExercise> $exercises
     */
    private function renumberExercises(array $exercises): void
    {
        foreach ($exercises as $index => $exercise) {
            $exercise->setPosition($index + 1);
        }
    }
}
