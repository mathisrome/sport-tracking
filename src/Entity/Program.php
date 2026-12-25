<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProgramStatus;
use App\Repository\ProgramRepository;
use App\Util\BlankText;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A training program (§5.3): written by its author (the athlete themself or their coach) for one
 * athlete, made of weeks (S1, S2…), each of 1 to 7 days.
 *
 * Never deleted: "deleting" archives it, and it still counts in the quota; only the athlete's account
 * deletion takes it away (AccountEraser, database cascade). An athlete has at most
 * one active program (unique index UNIQ_PROGRAM_ACTIVE_ATHLETE on activeAthlete, see CoachAthlete).
 */
#[ORM\Entity(repositoryClass: ProgramRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: self::UNIQUE_ACTIVE_ATHLETE, fields: ['activeAthlete'])]
class Program
{
    public const string UNIQUE_ACTIVE_ATHLETE = 'UNIQ_PROGRAM_ACTIVE_ATHLETE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $athlete;

    /**
     * The athlete while the program is active, else null: only carries UNIQUE_ACTIVE_ATHLETE (NULLs never
     * collide). Kept in step by the methods that change the status or the athlete.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?User $activeAthlete = null;

    /**
     * Null once the author's account is deleted (AccountEraser): a coach who leaves the platform takes
     * their account, not their athletes' programs and history.
     */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $author;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'program.name.required')]
    #[Assert\Length(min: 3, max: 100, minMessage: 'program.name.too_short')]
    private string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $goal = null;

    #[ORM\Column(length: 10, enumType: ProgramStatus::class)]
    private ProgramStatus $status = ProgramStatus::Draft;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startDate;

    /** Indicative only, to show "S2/4": the program goes on until it is archived. */
    #[ORM\Column(type: Types::SMALLINT)]
    #[Assert\Range(notInRangeMessage: 'program.planned_weeks.range', min: 1, max: 52)]
    private int $plannedWeeks = 4;

    /** @var Collection<int, ProgramWeek> */
    #[ORM\OneToMany(targetEntity: ProgramWeek::class, mappedBy: 'program', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => \SortDirection::Ascending])]
    #[Assert\Valid]
    private Collection $weeks;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    public function __construct(User $athlete, User $author, string $name, \DateTimeImmutable $startDate, ?\DateTimeImmutable $createdAt = null)
    {
        $this->athlete = $athlete;
        $this->author = $author;
        $this->setName($name);
        $this->startDate = $startDate;
        $this->weeks = new ArrayCollection();
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    #[ORM\PreUpdate]
    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAthlete(): User
    {
        return $this->athlete;
    }

    public function setAthlete(User $athlete): static
    {
        $this->athlete = $athlete;
        if ($this->isActive()) {
            $this->activeAthlete = $athlete;
        }

        return $this;
    }

    /**
     * Null when the author deleted their account.
     */
    public function getAuthor(): ?User
    {
        return $this->author;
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

    public function getGoal(): ?string
    {
        return $this->goal;
    }

    public function setGoal(?string $goal): static
    {
        $this->goal = BlankText::toNull($goal);

        return $this;
    }

    public function getStatus(): ProgramStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return ProgramStatus::Active === $this->status;
    }

    public function isDraft(): bool
    {
        return ProgramStatus::Draft === $this->status;
    }

    public function isArchived(): bool
    {
        return ProgramStatus::Archived === $this->status;
    }

    /**
     * Validate the entity afterwards (or rely on the database): the athlete may already have an
     * active program.
     */
    public function activate(): static
    {
        if ($this->isArchived()) {
            throw new \LogicException('An archived program cannot be activated again.');
        }

        $this->status = ProgramStatus::Active;
        $this->activeAthlete = $this->athlete;

        return $this;
    }

    /**
     * "Deleting" a program (§5.3): it is kept, and still counts in the quota.
     */
    public function archive(): static
    {
        $this->status = ProgramStatus::Archived;
        $this->activeAthlete = null;

        return $this;
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeImmutable $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getPlannedWeeks(): int
    {
        return $this->plannedWeeks;
    }

    public function setPlannedWeeks(int $plannedWeeks): static
    {
        $this->plannedWeeks = $plannedWeeks;

        return $this;
    }

    /**
     * @return Collection<int, ProgramWeek>
     */
    public function getWeeks(): Collection
    {
        return $this->weeks;
    }

    /**
     * Appends a new draft week, numbered after the last one.
     */
    public function addWeek(?ProgramWeek $duplicatedFrom = null): ProgramWeek
    {
        $number = max([0, ...$this->weeks->map(static fn (ProgramWeek $week): int => $week->getNumber())]) + 1;

        $week = new ProgramWeek($this, $number, $duplicatedFrom);
        $this->weeks->add($week);

        return $week;
    }

    /**
     * A new draft week, numbered after the last one, with a deep copy of $source's days and prescribed
     * exercises; $source is left unchanged.
     */
    public function duplicateWeek(ProgramWeek $source): ProgramWeek
    {
        if ($source->getProgram() !== $this) {
            throw new \DomainException('Only a week of this program is duplicated.');
        }

        return $this->addWeek($source)->copyDaysFrom($source);
    }

    public function getWeek(int $number): ?ProgramWeek
    {
        return $this->weeks->findFirst(static fn (int $key, ProgramWeek $week): bool => $week->getNumber() === $number);
    }

    /**
     * The published weeks, in order: all the athlete sees of the program.
     *
     * @return list<ProgramWeek>
     */
    public function getPublishedWeeks(): array
    {
        return array_values(array_filter($this->weeks->getValues(), static fn (ProgramWeek $week): bool => $week->isPublished()));
    }

    /**
     * Week number of $date counted from the start date: 1 for its first 7 days (and before it), 2 for
     * the next 7….
     */
    public function weekNumberOn(\DateTimeImmutable $date): int
    {
        $start = $this->startDate->setTime(0, 0);
        $day = $date->setTimezone($start->getTimezone())->setTime(0, 0);
        if ($day <= $start) {
            return 1;
        }

        return intdiv((int) $start->diff($day)->days, 7) + 1;
    }

    /**
     * The week the athlete plays on $date (§5.3): the most recent published week numbered up to the
     * week of $date, so a week not published in time replays the previous one; when none is (only later
     * weeks are published), the last published one. Null while no week is published.
     */
    public function playedWeekOn(\DateTimeImmutable $date): ?ProgramWeek
    {
        $published = $this->getPublishedWeeks();
        $current = $this->weekNumberOn($date);
        $due = array_values(array_filter($published, static fn (ProgramWeek $week): bool => $week->getNumber() <= $current));

        return $due[\count($due) - 1] ?? $published[\count($published) - 1] ?? null;
    }

    /**
     * A new draft program by $author for the same athlete: same goal, dates and weeks (all drafts,
     * deep copies of the days and prescribed exercises).
     */
    public function duplicate(User $author, string $name): self
    {
        $copy = new self($this->athlete, $author, $name, $this->startDate);
        $copy->goal = $this->goal;
        $copy->plannedWeeks = $this->plannedWeeks;
        foreach ($this->weeks as $week) {
            $copy->addWeek()->copyDaysFrom($week);
        }

        return $copy;
    }

    public function isAuthoredBy(User $user): bool
    {
        return $this->author === $user;
    }

    public function removeWeek(ProgramWeek $week): static
    {
        $this->weeks->removeElement($week);

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
