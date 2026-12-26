<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\SetType;
use App\Repository\SessionExerciseRepository;
use App\Util\BlankText;
use App\Util\ExerciseLetter;
use App\ValueObject\Load;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An exercise of a workout session (§5.5): a copy of its prescription taken at launch, its order
 * (letter), the athlete's note, whether it was skipped, and its logged sets.
 *
 * Keeps a link to the prescribed row it was copied from (MCD §4.4), for the "previous week" (§5.8);
 * the copy still tells what was prescribed once that row is gone (SET NULL). Like ProgramExercise,
 * the library exercise cannot be deleted while a session uses it (foreign key, NO ACTION).
 */
#[ORM\Entity(repositoryClass: SessionExerciseRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_SESSION_EXERCISE_POSITION', fields: ['session', 'position'])]
class SessionExercise
{
    public const int NOTE_MAX_LENGTH = 2000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'exercises')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private WorkoutSession $session;

    /** Eager: every card shows its name. */
    #[ORM\ManyToOne(fetch: 'EAGER')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Exercise $exercise;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?ProgramExercise $sourceProgramExercise;

    /** 1 = A, 2 = B… */
    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Embedded(class: Prescription::class, columnPrefix: 'prescription_')]
    private Prescription $prescription;

    /** Health data (an athlete can write about a pain): encrypted in the database. */
    #[ORM\Column(name: 'athlete_note_encrypted', type: 'encrypted_text', nullable: true)]
    private ?string $athleteNote = null;

    #[ORM\Column]
    private bool $skipped = false;

    /** @var Collection<int, SetLog> */
    #[ORM\OneToMany(targetEntity: SetLog::class, mappedBy: 'sessionExercise', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['setNumber' => \SortDirection::Ascending])]
    private Collection $setLogs;

    /**
     * Use WorkoutSession::start(), which copies the day's exercises.
     */
    public function __construct(WorkoutSession $session, Exercise $exercise, int $position, Prescription $prescription, ?ProgramExercise $sourceProgramExercise = null)
    {
        $this->session = $session;
        $this->exercise = $exercise;
        $this->position = $position;
        $this->prescription = $prescription;
        $this->sourceProgramExercise = $sourceProgramExercise;
        $this->setLogs = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSession(): WorkoutSession
    {
        return $this->session;
    }

    public function getExercise(): Exercise
    {
        return $this->exercise;
    }

    public function getSourceProgramExercise(): ?ProgramExercise
    {
        return $this->sourceProgramExercise;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getLetter(): string
    {
        return ExerciseLetter::fromPosition($this->position);
    }

    public function getPrescription(): Prescription
    {
        return $this->prescription;
    }

    public function getAthleteNote(): ?string
    {
        return $this->athleteNote;
    }

    public function setAthleteNote(?string $athleteNote): static
    {
        $this->athleteNote = BlankText::toNull($athleteNote);

        return $this;
    }

    public function isSkipped(): bool
    {
        return $this->skipped;
    }

    public function setSkipped(bool $skipped): static
    {
        $this->skipped = $skipped;

        return $this;
    }

    /**
     * The logged sets of $type, by number.
     *
     * @return list<SetLog>
     */
    public function getSetLogs(SetType $type): array
    {
        $sets = array_values(array_filter($this->setLogs->getValues(), static fn (SetLog $set): bool => $set->getType() === $type));
        usort($sets, static fn (SetLog $a, SetLog $b): int => $a->getSetNumber() <=> $b->getSetNumber());

        return $sets;
    }

    /**
     * The work sets logged without their RPE, which is optional unless required (App\Service\RpeRequirement). None on
     * a skipped exercise: nothing is asked about it, and correcting one of its sets would un-skip it (logSet()). None
     * on a timed one: its time says more.
     *
     * @return list<SetLog>
     */
    public function getSetsWithoutRpe(): array
    {
        return $this->skipped || $this->prescription->isTimed() ? [] : array_values(array_filter($this->getSetLogs(SetType::Work), static fn (SetLog $set): bool => null === $set->getRpe()));
    }

    public function getSetLog(SetType $type, int $number): ?SetLog
    {
        return $this->setLogs->findFirst(static fn (int $key, SetLog $set): bool => $set->getType() === $type && $set->getSetNumber() === $number);
    }

    /**
     * The highest set number logged for $type, 0 when none is.
     */
    public function getLastSetNumber(SetType $type): int
    {
        return max([0, ...array_map(static fn (SetLog $set): int => $set->getSetNumber(), $this->getSetLogs($type))]);
    }

    /**
     * Whether the sets of $type are done against the clock: the work sets of a timed exercise.
     */
    public function isTimed(SetType $type): bool
    {
        return SetType::Work === $type && $this->prescription->isTimed();
    }

    /**
     * How many rows of $type the session screen shows: the prescribed sets, or as many as were logged, or $shown when rows were added on the screen.
     */
    public function countSetRows(SetType $type, int $shown = 0): int
    {
        return max($this->prescribedRows($type), $this->getLastSetNumber($type), $shown);
    }

    /**
     * The row of $type that may be removed from the screen: the last of its countSetRows(), when it is empty
     * and past the prescribed sets.
     */
    public function getRemovableRow(SetType $type, int $shown = 0): ?int
    {
        $last = $this->countSetRows($type, $shown);

        return $this->isAddedRow($type, $last) && !$this->getSetLog($type, $last) instanceof SetLog ? $last : null;
    }

    /**
     * Whether row $number of $type is past the prescribed sets: added by the athlete.
     */
    public function isAddedRow(SetType $type, int $number): bool
    {
        return $number > $this->prescribedRows($type);
    }

    /**
     * For a warm-up range ("2-3"), its minimum: the athlete adds the optional ones.
     */
    private function prescribedRows(SetType $type): int
    {
        return SetType::Work === $type ? $this->prescription->getSets() : $this->prescription->getWarmupSets()->min ?? 0;
    }

    /**
     * Logs set $number of $type, or corrects it when it was already logged. A logged set means the
     * exercise is done after all: it is no longer skipped.
     *
     * @param numeric-string|null $rpe
     */
    public function logSet(SetType $type, int $number, int $reps, ?Load $load, ?string $loadLabel, ?string $rpe, \DateTimeImmutable $loggedAt, ?int $durationSeconds = null): SetLog
    {
        if ($number < 1) {
            throw new \DomainException('Set numbers start at 1.');
        }

        $set = $this->getSetLog($type, $number);
        if (!$set instanceof SetLog) {
            $set = new SetLog($this, $type, $number);
            $this->setLogs->add($set);
        }
        $this->skipped = false;

        return $set->record($reps, $load, $loadLabel, $rpe, $loggedAt, $durationSeconds);
    }

    /**
     * Deletes set $number of $type (logged by mistake); the other sets keep their numbers. Nothing
     * happens when it was not logged.
     */
    public function removeSet(SetType $type, int $number): void
    {
        $set = $this->getSetLog($type, $number);
        if ($set instanceof SetLog) {
            $this->setLogs->removeElement($set);
        }
    }
}
