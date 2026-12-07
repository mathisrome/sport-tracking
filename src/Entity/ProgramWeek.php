<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ProgramWeekRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A week of a program (§5.3): a draft until it is published (publishedAt set, no status column,
 * MCD §4.9). It may have been duplicated from an earlier week.
 */
#[ORM\Entity(repositoryClass: ProgramWeekRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_PROGRAM_WEEK_NUMBER', fields: ['program', 'number'])]
class ProgramWeek
{
    public const int MAX_DAYS = 7;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'weeks')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Program $program;

    /** 1, 2, 3… (S1, S2…) */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Positive]
    private int $number;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?ProgramWeek $duplicatedFrom;

    /** Null = draft. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    /** @var Collection<int, ProgramDay> */
    #[ORM\OneToMany(targetEntity: ProgramDay::class, mappedBy: 'week', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Assert\Count(max: self::MAX_DAYS, maxMessage: 'program_week.too_many_days')]
    #[Assert\Unique(
        message: 'program_week.day_position_taken',
        normalizer: static function (ProgramDay $day): int { return $day->getPosition(); },
        errorPath: 'position',
    )]
    #[Assert\Valid]
    private Collection $days;

    /**
     * Use Program::addWeek(), which numbers the week.
     */
    public function __construct(Program $program, int $number, ?ProgramWeek $duplicatedFrom = null)
    {
        $this->program = $program;
        $this->number = $number;
        $this->duplicatedFrom = $duplicatedFrom;
        $this->days = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProgram(): Program
    {
        return $this->program;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getDuplicatedFrom(): ?ProgramWeek
    {
        return $this->duplicatedFrom;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function isPublished(): bool
    {
        return $this->publishedAt instanceof \DateTimeImmutable;
    }

    public function publish(?\DateTimeImmutable $publishedAt = null): static
    {
        $this->publishedAt ??= $publishedAt ?? new \DateTimeImmutable();

        return $this;
    }

    /**
     * @return Collection<int, ProgramDay>
     */
    public function getDays(): Collection
    {
        return $this->days;
    }

    /**
     * Appends a day at the first free position (1–7).
     */
    public function addDay(string $name): ProgramDay
    {
        if ($this->isFull()) {
            throw new \LogicException(\sprintf('A week has at most %d days.', self::MAX_DAYS));
        }

        $taken = [];
        foreach ($this->days as $day) {
            $taken[$day->getPosition()] = true;
        }
        $position = 1;
        while (isset($taken[$position])) {
            ++$position;
        }

        $day = new ProgramDay($this, $position, $name);
        $this->days->add($day);

        return $day;
    }

    public function isFull(): bool
    {
        return $this->days->count() >= self::MAX_DAYS;
    }

    /**
     * Days in their order (the collection keeps its loading order when positions change in memory).
     *
     * @return list<ProgramDay>
     */
    public function getOrderedDays(): array
    {
        $days = $this->days->getValues();
        usort($days, static fn (ProgramDay $a, ProgramDay $b): int => $a->getPosition() <=> $b->getPosition());

        return $days;
    }

    /**
     * Removes the day and closes the gap it leaves.
     */
    public function removeDay(ProgramDay $day): static
    {
        $this->days->removeElement($day);
        $this->renumberDays();

        return $this;
    }

    /**
     * Swaps the day with its neighbour, one place earlier (-1) or later (+1); nothing at either end.
     * Two positions change in one flush: UNIQ_PROGRAM_DAY_POSITION is checked at commit.
     */
    public function moveDay(ProgramDay $day, int $offset): static
    {
        $days = $this->getOrderedDays();
        $index = array_search($day, $days, true);
        $neighbour = false === $index ? null : ($days[$index + $offset] ?? null);
        if (null === $neighbour || 0 === $offset) {
            return $this;
        }

        $position = $day->getPosition();
        $day->setPosition($neighbour->getPosition());
        $neighbour->setPosition($position);

        return $this;
    }

    /**
     * Inserts a copy of the day (name, suggested weekday, prescribed exercises) right after it.
     */
    public function duplicateDay(ProgramDay $source): ProgramDay
    {
        if ($this->isFull()) {
            throw new \LogicException(\sprintf('A week has at most %d days.', self::MAX_DAYS));
        }

        $this->renumberDays();
        foreach ($this->days as $day) {
            if ($day->getPosition() > $source->getPosition()) {
                $day->setPosition($day->getPosition() + 1);
            }
        }

        $copy = $source->copyTo($this, $source->getPosition() + 1);
        $this->days->add($copy);

        return $copy;
    }

    /**
     * Deep copy of every day of $source (MCD: duplicating a week or a program), appended to this week.
     */
    public function copyDaysFrom(self $source): static
    {
        $offset = $this->days->count();
        foreach ($source->getOrderedDays() as $index => $day) {
            $this->days->add($day->copyTo($this, $offset + $index + 1));
        }

        return $this;
    }

    /**
     * Positions 1, 2, 3… in the current order.
     */
    private function renumberDays(): void
    {
        foreach ($this->getOrderedDays() as $index => $day) {
            $day->setPosition($index + 1);
        }
    }
}
