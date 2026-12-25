<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SetTechnique;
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
 * migration since the ORM mapping cannot express it. Uniqueness is kept by ProgramWeek, which
 * renumbers its days: MariaDB checks a unique index row by row, so two days swapping places in one
 * flush would collide.
 */
#[ORM\Entity(repositoryClass: ProgramDayRepository::class)]
#[ORM\Index(name: 'IDX_PROGRAM_DAY_POSITION', fields: ['week', 'position'])]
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
    #[Assert\NotBlank(message: 'program_day.name.required')]
    #[Assert\Length(max: 100)]
    private string $name;

    /** ISO-8601 day of the week, 1 = Monday … 7 = Sunday. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Assert\Range(min: 1, max: 7)]
    private ?int $suggestedWeekday = null;

    /** @var Collection<int, ProgramExercise> Extra lazy: the remove-day dialog only counts them. */
    #[ORM\OneToMany(targetEntity: ProgramExercise::class, mappedBy: 'day', cascade: ['persist'], fetch: 'EXTRA_LAZY', orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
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
        $this->normalizeBlocks();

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
     * Removes the exercise and closes the gap it leaves: the next letters move up (C becomes B…). A block
     * left with one exercise is undone.
     */
    public function removeExercise(ProgramExercise $exercise): static
    {
        $this->exercises->removeElement($exercise);
        $this->renumberExercises($this->getOrderedExercises());
        $this->normalizeBlocks();

        return $this;
    }

    /**
     * Puts the exercises in the given order (drag and drop) and recomputes their letters. Exercises of
     * this day left out keep their relative order, after the given ones; others are ignored.
     * An exercise dropped out of its block leaves it; one dropped between two exercises of a block splits it.
     *
     * @param list<ProgramExercise> $order
     */
    public function reorderExercises(array $order): static
    {
        $order = array_values(array_filter($order, $this->exercises->contains(...)));
        $rest = array_filter($this->getOrderedExercises(), static fn (ProgramExercise $exercise): bool => !\in_array($exercise, $order, true));
        $this->renumberExercises([...$order, ...array_values($rest)]);
        $this->normalizeBlocks();

        return $this;
    }

    /**
     * Moves the exercise one place earlier (-1) or later (+1); nothing at either end. It moves within its
     * block, or out of it at its edge; it jumps over a whole neighbouring block rather than splitting it.
     */
    public function moveExercise(ProgramExercise $exercise, int $offset): static
    {
        $exercises = $this->getOrderedExercises();
        $index = array_search($exercise, $exercises, true);
        $step = $offset <=> 0;
        if (false === $index || 0 === $step || !isset($exercises[$index + $step])) {
            return $this;
        }

        $target = $index + $step;
        $neighbourBlock = $exercises[$target]->getPrescription()->getGroupKey();
        if (null !== $neighbourBlock && $neighbourBlock !== $exercise->getPrescription()->getGroupKey()) {
            while ($neighbourBlock === ($exercises[$target + $step] ?? null)?->getPrescription()->getGroupKey()) {
                $target += $step;
            }
        }

        array_splice($exercises, $index, 1);
        array_splice($exercises, $target, 0, [$exercise]);
        $this->renumberExercises($exercises);
        $this->normalizeBlocks();

        return $this;
    }

    /**
     * Links consecutive exercises into one block (APS, Bi Set, Giant Set, Superset, §5.6), performed in
     * alternation. The blocks they already belong to join it whole: grouping B + C when A + B is a block
     * gives A + B + C.
     *
     * The block takes the given block technique, if any; otherwise its exercises keep theirs.
     *
     * @param list<ProgramExercise> $exercises at least two exercises of this day, consecutive
     *
     * @throws \DomainException when they are fewer than two, not all of this day, or not consecutive, or the
     *                          technique is no block technique
     */
    public function groupExercises(array $exercises, ?SetTechnique $technique = null): static
    {
        if ($technique instanceof SetTechnique && !$technique->isBlockTechnique()) {
            throw new \DomainException(\sprintf('"%s" is no block technique.', $technique->value));
        }

        $ordered = $this->getOrderedExercises();
        $indexes = [];
        foreach ($exercises as $exercise) {
            $index = array_search($exercise, $ordered, true);
            if (false === $index) {
                throw new \DomainException('Only exercises of this day are grouped.');
            }
            $indexes[$index] = $index;
        }
        sort($indexes);
        if (\count($indexes) < 2 || end($indexes) - $indexes[0] !== \count($indexes) - 1) {
            throw new \DomainException('Only consecutive exercises are grouped.');
        }

        $joined = [];
        foreach ($indexes as $index) {
            $joined[] = $ordered[$index]->getPrescription()->getGroupKey();
        }
        $key = 1 + max([0, ...array_map(static fn (ProgramExercise $e): int => (int) $e->getPrescription()->getGroupKey(), $ordered)]);
        foreach ($ordered as $index => $exercise) {
            $block = $exercise->getPrescription()->getGroupKey();
            if (\in_array($index, $indexes, true) || (null !== $block && \in_array($block, $joined, true))) {
                $exercise->getPrescription()->setGroupKey($key);
            }
        }
        $this->normalizeBlocks();
        if ($technique instanceof SetTechnique) {
            $this->setBlockTechnique($exercises[0], $technique);
        }

        return $this;
    }

    /**
     * Takes the exercise out of its block. The block is undone when one exercise is left, and split in
     * two when the exercise was in its middle.
     */
    public function ungroupExercise(ProgramExercise $exercise): static
    {
        if ($this->exercises->contains($exercise)) {
            $exercise->getPrescription()->setGroupKey(null);
            $this->normalizeBlocks();
        }

        return $this;
    }

    /**
     * Undoes the whole block the exercise belongs to: each of its exercises is alone again.
     */
    public function ungroupBlock(ProgramExercise $exercise): static
    {
        $key = $exercise->getPrescription()->getGroupKey();
        if (null === $key || !$this->exercises->contains($exercise)) {
            return $this;
        }

        foreach ($this->getBlocks() as $block) {
            if (\in_array($exercise, $block, true)) {
                foreach ($block as $member) {
                    $member->getPrescription()->setGroupKey(null);
                }
            }
        }
        $this->normalizeBlocks();

        return $this;
    }

    /**
     * Gives every exercise of the exercise's block the same block technique (Superset, Bi Set, Giant Set, APS).
     *
     * @throws \DomainException when the technique is no block technique, or the exercise is in no block of this day
     */
    public function setBlockTechnique(ProgramExercise $exercise, SetTechnique $technique): static
    {
        if (!$technique->isBlockTechnique()) {
            throw new \DomainException(\sprintf('"%s" is no block technique.', $technique->value));
        }

        foreach ($this->getBlocks() as $block) {
            if (\count($block) > 1 && \in_array($exercise, $block, true)) {
                foreach ($block as $member) {
                    $member->getPrescription()->setTechnique($technique);
                }

                return $this;
            }
        }

        throw new \DomainException('Only the exercises of a block share a block technique.');
    }

    /**
     * The exercises in their order, by block: one list per block, a lone exercise being a block of one (§5.6).
     *
     * @return list<list<ProgramExercise>>
     */
    public function getBlocks(): array
    {
        $blocks = [];
        $block = [];
        $previous = null;
        foreach ($this->getOrderedExercises() as $exercise) {
            $key = $exercise->getPrescription()->getGroupKey();
            if ([] !== $block && (null === $key || $key !== $previous)) {
                $blocks[] = $block;
                $block = [];
            }
            $block[] = $exercise;
            $previous = $key;
        }
        if ([] !== $block) {
            $blocks[] = $block;
        }

        return $blocks;
    }

    /**
     * Keeps the blocks consecutive after any change of order: each run of consecutive exercises sharing
     * a group key is a block, numbered 1, 2… in the day's order; a run of one exercise is no block, and
     * loses its block technique (Superset…).
     */
    private function normalizeBlocks(): void
    {
        $number = 0;
        foreach ($this->getBlocks() as $block) {
            $key = \count($block) > 1 ? ++$number : null;
            foreach ($block as $exercise) {
                $prescription = $exercise->getPrescription();
                $prescription->setGroupKey($key);
                // An exercise alone keeps no block type: a superset of one is plain sets.
                if (null === $key && $prescription->getTechnique()->isBlockTechnique()) {
                    $prescription->setTechnique(SetTechnique::StraightSet);
                }
            }
        }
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
