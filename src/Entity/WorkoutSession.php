<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\WorkoutSessionStatus;
use App\Repository\WorkoutSessionRepository;
use App\Util\BlankText;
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

    public const int RPE_MIN = 1;
    public const int RPE_MAX = 10;
    public const int DURATION_MIN = 1;
    public const int DURATION_MAX = 300;
    public const int NOTE_MAX_LENGTH = 2000;

    /** How long after its end its athlete may still correct it (§6.2 A6). */
    public const int CORRECTION_HOURS = 24;

    /** 1–10, given on the session summary (A5). */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $sessionRpe = null;

    /** Corrected by the athlete on the summary (A5); null: the elapsed time is shown. */
    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    private ?int $durationMinutes = null;

    /** Health data (an athlete can write about a pain): encrypted in the database. */
    #[ORM\Column(name: 'athlete_note_encrypted', type: 'encrypted_text', nullable: true)]
    private ?string $athleteNote = null;

    /** What the coach answers about it (C4): it may mention a pain the athlete spoke of, so it is encrypted too. */
    #[ORM\Column(type: 'encrypted_text', nullable: true)]
    private ?string $coachComment = null;

    /** When the coach last wrote their comment; null without one. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $coachCommentedAt = null;

    /** When its athlete last corrected it after its end (A6): their coach sees it marked "corrected". */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $correctedAt = null;

    /** 1-based index of the block on screen. */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    private int $currentBlock = 1;

    /** @var Collection<int, SessionExercise> */
    #[ORM\OneToMany(targetEntity: SessionExercise::class, mappedBy: 'session', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => \SortDirection::Ascending])]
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

    public function isCompleted(): bool
    {
        return WorkoutSessionStatus::Completed === $this->status;
    }

    /**
     * "Fin de séance" (§4 journey 2), on the last block: the session is over, its summary (A5) follows.
     * Only a session in progress ends: ending it twice keeps the first end.
     */
    public function finish(\DateTimeImmutable $at): static
    {
        if ($this->isInProgress()) {
            $this->status = WorkoutSessionStatus::Completed;
            $this->finishedAt = $at;
        }

        return $this;
    }

    /**
     * Until when its athlete may correct it (§6.2 A6); null when it is not completed.
     */
    public function getCorrectableUntil(): ?\DateTimeImmutable
    {
        return $this->isCompleted() ? $this->finishedAt?->modify(\sprintf('+%d hours', self::CORRECTION_HOURS)) : null;
    }

    /**
     * Whether its athlete may still correct it at $now: completed less than 24 h ago. It is frozen afterwards.
     */
    public function isCorrectable(\DateTimeImmutable $now): bool
    {
        $until = $this->getCorrectableUntil();

        return $until instanceof \DateTimeImmutable && $now < $until;
    }

    /**
     * Something logged was changed at $at. Before the end of the session, that is only playing it: no mark.
     */
    public function markCorrected(\DateTimeImmutable $at): static
    {
        if ($this->isCompleted()) {
            $this->correctedAt = $at;
        }

        return $this;
    }

    public function getCorrectedAt(): ?\DateTimeImmutable
    {
        return $this->correctedAt;
    }

    public function isCorrected(): bool
    {
        return $this->correctedAt instanceof \DateTimeImmutable;
    }

    /**
     * What the athlete felt (A5, §7 "Fin de séance"): session RPE, corrected duration, note; each optional.
     */
    public function recordFeedback(?int $sessionRpe, ?int $durationMinutes, ?string $athleteNote): static
    {
        $this->sessionRpe = $sessionRpe;
        $this->durationMinutes = $durationMinutes;
        $this->athleteNote = BlankText::toNull($athleteNote);

        return $this;
    }

    /**
     * Minutes between launch and end, rounded, at least 1; null while the session is not over.
     */
    public function getElapsedMinutes(): ?int
    {
        if (!$this->finishedAt instanceof \DateTimeImmutable) {
            return null;
        }

        return max(self::DURATION_MIN, (int) round(($this->finishedAt->getTimestamp() - $this->startedAt->getTimestamp()) / 60));
    }

    /**
     * The duration shown on the summary: the athlete's correction, else the elapsed time.
     */
    public function getDuration(): ?int
    {
        return $this->durationMinutes ?? $this->getElapsedMinutes();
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

    /**
     * The coach's comment, written or changed at $at; blank removes it. The same text again changes nothing.
     */
    public function comment(?string $comment, \DateTimeImmutable $at): static
    {
        $comment = BlankText::toNull($comment);
        if ($comment !== $this->coachComment) {
            $this->coachComment = $comment;
            $this->coachCommentedAt = null === $comment ? null : $at;
        }

        return $this;
    }

    public function getCoachComment(): ?string
    {
        return $this->coachComment;
    }

    public function getCoachCommentedAt(): ?\DateTimeImmutable
    {
        return $this->coachCommentedAt;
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
