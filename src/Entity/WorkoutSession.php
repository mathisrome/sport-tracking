<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WorkoutSessionStatus;
use App\Repository\WorkoutSessionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A workout session (§5.5): one program day played by its athlete, with a copy of the day's
 * prescription taken at launch (SessionExercise), so that the coach's later changes never alter it.
 *
 * No athlete nor program column (MCD §4.2): both come from the day, which never changes. The
 * calendar week number is stored, though (MCD §4.10): it is frozen at launch, like the prescription.
 * A day already played cannot be removed from the editor (ProgramEditor::removeDay()); the database
 * still cascades, so that deleting a whole account (and its programs) is possible.
 *
 * Played block by block (§5.6: an exercise alone, or consecutive exercises sharing a group key);
 * the block shown is stored, so that a paused session (✕, still in progress) resumes where it was.
 */
#[ORM\Entity(repositoryClass: WorkoutSessionRepository::class)]
#[ORM\Index(name: 'IDX_WORKOUT_SESSION_DAY_STATUS', fields: ['programDay', 'status', 'finishedAt'])]
class WorkoutSession
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ProgramDay $programDay;

    /** Calendar week of the program at launch: may differ from the played week, when a week is replayed. */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $programWeekNumber;

    #[ORM\Column(length: 12, enumType: WorkoutSessionStatus::class)]
    private WorkoutSessionStatus $status = WorkoutSessionStatus::InProgress;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    /** 1–10, given on the session summary (A5). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $sessionRpe = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $durationMinutes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $athleteNote = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $coachComment = null;

    /** 1-based index of the block on screen. */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    private int $currentBlock = 1;

    /** @var Collection<int, SessionExercise> */
    #[ORM\OneToMany(targetEntity: SessionExercise::class, mappedBy: 'session', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $exercises;

    private function __construct(ProgramDay $programDay, int $programWeekNumber, \DateTimeImmutable $startedAt)
    {
        $this->programDay = $programDay;
        $this->programWeekNumber = $programWeekNumber;
        $this->startedAt = $startedAt;
        $this->exercises = new ArrayCollection();
    }

    /**
     * Launches $day: its exercises in their order, each with a copy of its prescription.
     */
    public static function start(ProgramDay $day, int $programWeekNumber, \DateTimeImmutable $startedAt): self
    {
        $session = new self($day, $programWeekNumber, $startedAt);
        foreach ($day->getOrderedExercises() as $programExercise) {
            $session->exercises->add(new SessionExercise(
                $session,
                $programExercise->getExercise(),
                $programExercise->getPosition(),
                clone $programExercise->getPrescription(),
                $programExercise,
            ));
        }

        return $session;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProgramDay(): ProgramDay
    {
        return $this->programDay;
    }

    public function getProgram(): Program
    {
        return $this->programDay->getWeek()->getProgram();
    }

    public function getAthlete(): User
    {
        return $this->getProgram()->getAthlete();
    }

    public function getProgramWeekNumber(): int
    {
        return $this->programWeekNumber;
    }

    public function getStatus(): WorkoutSessionStatus
    {
        return $this->status;
    }

    public function isInProgress(): bool
    {
        return WorkoutSessionStatus::InProgress === $this->status;
    }

    /**
     * Whether it was launched on the calendar day of $now: a session in progress is only resumed that day.
     */
    public function isStartedOn(\DateTimeImmutable $now): bool
    {
        return $this->startedAt->format('Y-m-d') === $now->setTimezone($this->startedAt->getTimezone())->format('Y-m-d');
    }

    /**
     * Left in progress and never ended (§5.5 `abandoned`): what was logged stays.
     */
    public function abandon(\DateTimeImmutable $at): static
    {
        if ($this->isInProgress()) {
            $this->status = WorkoutSessionStatus::Abandoned;
            $this->finishedAt = $at;
        }

        return $this;
    }

    public function getStartedAt(): \DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getSessionRpe(): ?int
    {
        return $this->sessionRpe;
    }

    public function getDurationMinutes(): ?int
    {
        return $this->durationMinutes;
    }

    public function getAthleteNote(): ?string
    {
        return $this->athleteNote;
    }

    public function getCoachComment(): ?string
    {
        return $this->coachComment;
    }

    /**
     * @return list<SessionExercise>
     */
    public function getExercises(): array
    {
        $exercises = $this->exercises->getValues();
        usort($exercises, static fn (SessionExercise $a, SessionExercise $b): int => $a->getPosition() <=> $b->getPosition());

        return $exercises;
    }

    /**
     * The exercises by block (§5.6): one list per block, a lone exercise being a block of one.
     *
     * @return list<list<SessionExercise>>
     */
    public function getBlocks(): array
    {
        $blocks = [];
        $block = [];
        $previous = null;
        foreach ($this->getExercises() as $exercise) {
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
     * The block on screen, 1-based, within the session's blocks.
     */
    public function getCurrentBlock(): int
    {
        return max(1, min($this->currentBlock, \count($this->getBlocks())));
    }

    /**
     * Moves to block $number (1-based), kept within the session's blocks.
     */
    public function goToBlock(int $number): static
    {
        $this->currentBlock = max(1, min($number, \count($this->getBlocks())));

        return $this;
    }

    /**
     * The exercises of the block on screen (none for a day without exercises).
     *
     * @return list<SessionExercise>
     */
    public function getCurrentBlockExercises(): array
    {
        return $this->getBlocks()[$this->getCurrentBlock() - 1] ?? [];
    }

    public function getExercise(int $id): ?SessionExercise
    {
        return $this->exercises->findFirst(static fn (int $key, SessionExercise $exercise): bool => $exercise->getId() === $id);
    }
}
