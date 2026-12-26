<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Repository\SetLogRepository;
use App\ValueObject\Load;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A set the athlete performed (§5.5, §7 "Série réalisée"), saved as soon as it is validated.
 *
 * Its load: see RecordsLoad. Warm-up and work sets are numbered apart (UNIQ_SET_LOG_NUMBER).
 * The drops of a drop set are part of it (SetDrop): the volume, the stats and the records only read the set itself.
 */
#[ORM\Entity(repositoryClass: SetLogRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_SET_LOG_NUMBER', fields: ['sessionExercise', 'type', 'setNumber'])]
class SetLog
{
    use RecordsLoad;

    public const string CHECK_LOAD_UNIT = 'CHK_SET_LOG_LOAD_UNIT';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'setLogs')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private SessionExercise $sessionExercise;

    #[ORM\Column(length: 10, enumType: SetType::class)]
    private SetType $type;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $setNumber;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $reps = null;

    /** @var numeric-string|null 1 to 10, by steps of 0.5 */
    #[ORM\Column(type: Types::DECIMAL, precision: 3, scale: 1, nullable: true)]
    private ?string $rpe = null;

    /** How long the set took, on a timed exercise (Prescription::isTimed()); null when the athlete did not time it. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $durationSeconds = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $loggedAt;

    /**
     * Eager: read with every list of sets, in one query for all of them.
     *
     * @var Collection<int, SetDrop>
     */
    #[ORM\OneToMany(targetEntity: SetDrop::class, mappedBy: 'setLog', cascade: ['persist'], fetch: 'EAGER', orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
    private Collection $drops;

    /**
     * Use SessionExercise::logSet().
     */
    public function __construct(SessionExercise $sessionExercise, SetType $type, int $setNumber)
    {
        $this->sessionExercise = $sessionExercise;
        $this->type = $type;
        $this->setNumber = $setNumber;
        $this->loggedAt = new \DateTimeImmutable();
        $this->drops = new ArrayCollection();
    }

    /**
     * @param numeric-string|null $rpe
     */
    public function record(int $reps, ?Load $load, ?string $loadLabel, ?string $rpe, \DateTimeImmutable $loggedAt, ?int $durationSeconds = null): static
    {
        $this->reps = $reps;
        $this->recordLoad($load, $loadLabel);
        $this->rpe = $rpe;
        $this->durationSeconds = $durationSeconds;
        $this->loggedAt = $loggedAt;

        return $this;
    }

    /**
     * Replaces the drops by $drops, in the order performed; an empty list removes them.
     *
     * @param list<array{reps: int, load: ?Load, loadLabel: ?string, rpe: ?numeric-string}> $drops
     */
    public function recordDrops(array $drops): void
    {
        // By position, the rows kept: Doctrine inserts before it deletes, and would break the unique index.
        $recorded = $this->getDrops();
        foreach ($drops as $index => ['reps' => $reps, 'load' => $load, 'loadLabel' => $loadLabel, 'rpe' => $rpe]) {
            $drop = $recorded[$index] ?? null;
            if (!$drop instanceof SetDrop) {
                $drop = new SetDrop($this, $index + 1);
                $this->drops->add($drop);
            }
            $drop->record($reps, $load, $loadLabel, $rpe);
        }
        foreach (\array_slice($recorded, \count($drops)) as $removed) {
            $this->drops->removeElement($removed);
        }
    }

    /**
     * What was performed, its drops included, the load as shown in $unit, to tell a correction from the same values validated again
     * (a load shown converted, since the athlete changed their unit, included).
     *
     * @return array{?int, ?string, ?string, ?float, ?int, list<array{int, ?string, ?string, ?float}>}
     */
    public function getPerformance(WeightUnit $unit): array
    {
        return [
            $this->reps,
            $this->getLoad()?->in($unit),
            $this->loadLabel,
            null === $this->rpe ? null : (float) $this->rpe,
            $this->durationSeconds,
            array_map(static fn (SetDrop $drop): array => [$drop->getReps(), $drop->getLoad()?->in($unit), $drop->getLoadLabel(), null === $drop->getRpe() ? null : (float) $drop->getRpe()], $this->getDrops()),
        ];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSessionExercise(): SessionExercise
    {
        return $this->sessionExercise;
    }

    public function getType(): SetType
    {
        return $this->type;
    }

    public function getSetNumber(): int
    {
        return $this->setNumber;
    }

    public function getReps(): ?int
    {
        return $this->reps;
    }

    /**
     * @return numeric-string|null
     */
    public function getRpe(): ?string
    {
        return $this->rpe;
    }

    public function getDurationSeconds(): ?int
    {
        return $this->durationSeconds;
    }

    /**
     * Whether this set did the same reps as $previous in less time. With other reps, or without both times,
     * nothing says so.
     */
    public function beatsTimeOf(self $previous): bool
    {
        return null !== $this->durationSeconds && null !== $previous->durationSeconds
            && $this->reps === $previous->reps && $this->durationSeconds < $previous->durationSeconds;
    }

    public function getLoggedAt(): \DateTimeImmutable
    {
        return $this->loggedAt;
    }

    /**
     * @return list<SetDrop> in the order performed
     */
    public function getDrops(): array
    {
        return array_values($this->drops->toArray());
    }
}
