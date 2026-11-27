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
        return null !== $this->publishedAt;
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

    public function removeDay(ProgramDay $day): static
    {
        $this->days->removeElement($day);

        return $this;
    }
}
