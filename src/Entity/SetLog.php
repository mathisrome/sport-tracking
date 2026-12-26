<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Repository\SetLogRepository;
use App\ValueObject\Load;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A set the athlete performed (§5.5, §7 "Série réalisée"), saved as soon as it is validated.
 *
 * The load is kept as typed with its unit (MCD §4.3), or replaced by a free label ("PDC",
 * "1 noir + 2 rouges"). A unit only goes with a numeric load: CHECK CHK_SET_LOG_LOAD_UNIT, declared
 * in the migration. Warm-up and work sets are numbered apart (UNIQ_SET_LOG_NUMBER).
 */
#[ORM\Entity(repositoryClass: SetLogRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_SET_LOG_NUMBER', fields: ['sessionExercise', 'type', 'setNumber'])]
class SetLog
{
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

    /** @var numeric-string|null as typed (Load::$value), at most 4 digits and 3 decimals */
    // LOAD is a reserved word in MariaDB: quoted.
    #[ORM\Column(name: '`load`', type: Types::DECIMAL, precision: 7, scale: 3, nullable: true)]
    private ?string $load = null;

    #[ORM\Column(length: 2, nullable: true, enumType: WeightUnit::class)]
    private ?WeightUnit $loadUnit = null;

    #[ORM\Column(length: 50, nullable: true)]
    private ?string $loadLabel = null;

    /** @var numeric-string|null 1 to 10, by steps of 0.5 */
    #[ORM\Column(type: Types::DECIMAL, precision: 3, scale: 1, nullable: true)]
    private ?string $rpe = null;

    /** How long the set took, on a timed exercise (Prescription::isTimed()); null when the athlete did not time it. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $durationSeconds = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $loggedAt;

    /**
     * Use SessionExercise::logSet().
     */
    public function __construct(SessionExercise $sessionExercise, SetType $type, int $setNumber)
    {
        $this->sessionExercise = $sessionExercise;
        $this->type = $type;
        $this->setNumber = $setNumber;
        $this->loggedAt = new \DateTimeImmutable();
    }

    /**
     * @param numeric-string|null $rpe
     */
    public function record(int $reps, ?Load $load, ?string $loadLabel, ?string $rpe, \DateTimeImmutable $loggedAt, ?int $durationSeconds = null): static
    {
        $this->reps = $reps;
        $this->load = $load?->value;
        $this->loadUnit = $load?->unit;
        $this->loadLabel = $load instanceof Load ? null : $loadLabel;
        $this->rpe = $rpe;
        $this->durationSeconds = $durationSeconds;
        $this->loggedAt = $loggedAt;

        return $this;
    }

    /**
     * What was performed, the load as shown in $unit, to tell a correction from the same values validated again
     * (a load shown converted, since the athlete changed their unit, included).
     *
     * @return array{?int, ?string, ?string, ?float, ?int}
     */
    public function getPerformance(WeightUnit $unit): array
    {
        return [$this->reps, $this->getLoad()?->in($unit), $this->loadLabel, null === $this->rpe ? null : (float) $this->rpe, $this->durationSeconds];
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
     * The numeric load in its own unit, null for a label or no load at all.
     */
    public function getLoad(): ?Load
    {
        return null === $this->load || !$this->loadUnit instanceof WeightUnit ? null : Load::tryFromInput($this->load, $this->loadUnit);
    }

    public function getLoadLabel(): ?string
    {
        return $this->loadLabel;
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
}
