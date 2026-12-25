<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ProgramData;
use App\Dto\ProgramFilter;
use App\Dto\ProgramRow;
use App\Dto\RemovedExercise;
use App\Entity\CoachAthlete;
use App\Entity\Exercise;
use App\Entity\Prescription;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramExercise;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\SetTechnique;
use App\Message\PublicationNotice;
use App\Repository\CoachAthleteRepository;
use App\Repository\ProgramRepository;
use App\Repository\WorkoutSessionRepository;
use App\Security\Voter\ProgramVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * C3 · Program editor, the same for a coach (for an athlete or themself) and an athlete writing their
 * own program (§4, journeys 1, 4, 5). Rights are checked by the callers (ProgramVoter).
 */
final readonly class ProgramEditor
{
    /** A newly prescribed exercise (edited afterwards): 3 × 8–12, 90 s of rest. */
    public const int DEFAULT_SETS = 3;
    public const array DEFAULT_REPS = [8, 12];
    public const int DEFAULT_REST_SECONDS = 90;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CoachAthleteRepository $coachAthleteRepository,
        private ProgramRepository $programRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private TranslatorInterface $translator,
        private WorkoutSessionRepository $workoutSessionRepository,
        private LockFactory $lockFactory,
        private MessageBusInterface $messageBus,
    ) {
    }

    /**
     * The programs the user follows or wrote and may still see, with the actions they are allowed;
     * with $athlete, the programs the user wrote for that athlete (C2, the athlete's page).
     *
     * @return list<ProgramRow>
     */
    public function rows(User $user, ProgramFilter $filter, ?User $athlete = null): array
    {
        return array_map(fn (Program $program): ProgramRow => new ProgramRow(
            (int) $program->getId(),
            $program->getName(),
            $program->getAthlete() === $user ? null : $program->getAthlete()->getDisplayName(),
            $program->isAuthoredBy($user) ? null : $program->getAuthor()?->getDisplayName() ?? $this->translator->trans('program.deleted_author'),
            $program->getStatus(),
            $program->getStartDate(),
            $program->getPlannedWeeks(),
            $this->authorizationChecker->isGranted(ProgramVoter::EDIT, $program),
            $this->authorizationChecker->isGranted(ProgramVoter::ARCHIVE, $program),
            $this->authorizationChecker->isGranted(ProgramVoter::DUPLICATE, $program),
        ), array_values(array_filter(
            $this->programRepository->findForUser($user, $filter, $athlete),
            // Not what a former coach wrote for an athlete who left.
            fn (Program $program): bool => $this->authorizationChecker->isGranted(ProgramVoter::VIEW, $program),
        )));
    }

    /**
     * Whom the author may write a program for: themself first, then a coach's active athletes.
     *
     * @return list<User>
     */
    public function athleteChoices(User $author): array
    {
        if (!$this->authorizationChecker->isGranted(User::ROLE_COACH)) {
            return [$author];
        }

        return [$author, ...array_map(static fn (CoachAthlete $link): User => $link->getAthlete() ?? throw new \LogicException('An active link has an athlete.'), $this->coachAthleteRepository->findActiveForCoach($author))];
    }

    /**
     * Defaults of a new program: for the author themself, starting today.
     */
    public function newData(User $author): ProgramData
    {
        $data = new ProgramData();
        $data->athlete = $author;
        $data->startDate = new \DateTimeImmutable('today');

        return $data;
    }

    /**
     * A draft program with its week 1 (§4).
     */
    public function create(User $author, ProgramData $data): Program
    {
        $program = new Program(
            $data->athlete ?? $author,
            $author,
            (string) $data->name,
            $data->startDate ?? new \DateTimeImmutable('today'),
        );
        $data->applyTo($program);
        $program->addWeek();

        $this->entityManager->persist($program);
        $this->entityManager->flush();

        return $program;
    }

    public function update(Program $program, ProgramData $data): void
    {
        $data->applyTo($program);
        $this->entityManager->flush();
    }

    /**
     * A draft copy, written by $author, named "<name> (copy)".
     */
    public function duplicate(Program $program, User $author): Program
    {
        $name = $this->translator->trans('program.duplicate.name', ['%name%' => $program->getName()]);
        $copy = $program->duplicate($author, mb_substr($name, 0, 100));

        $this->entityManager->persist($copy);
        $this->entityManager->flush();

        return $copy;
    }

    /**
     * "Deleting" a program (§5.3).
     */
    public function archive(Program $program): void
    {
        $program->archive();
        $this->entityManager->flush();
    }

    /**
     * Publishes the program (Draft → Active): its athlete follows it from then on, and is told so.
     *
     * @throws \DomainException when no week is published yet (key program.publish.no_published_week), or
     *                          the athlete already follows another program (program.publish.other_active, or
     *                          other_active_not_yours when the author did not write it and so does not see it)
     */
    public function publish(Program $program): void
    {
        if ([] === $program->getPublishedWeeks()) {
            throw new \DomainException('program.publish.no_published_week');
        }
        $active = $this->programRepository->findActiveFor($program->getAthlete());
        if ($active instanceof Program && $active !== $program) {
            throw new \DomainException($active->getAuthor() === $program->getAuthor() ? 'program.publish.other_active' : 'program.publish.other_active_not_yours');
        }

        $wasActive = $program->isActive();
        // Saved together: a publication whose notice was lost could not be published again.
        $this->entityManager->wrapInTransaction(function () use ($program, $wasActive): void {
            $program->activate();
            $this->entityManager->flush();
            if (!$wasActive) {
                $this->tellAthlete($program);
            }
        });
    }

    /**
     * A new draft week after the last one, a deep copy of $week (days and prescribed exercises).
     */
    public function duplicateWeek(ProgramWeek $week): ProgramWeek
    {
        $copy = $week->getProgram()->duplicateWeek($week);
        $this->entityManager->flush();

        return $copy;
    }

    /**
     * Shows the week to the athlete, who is told so once they follow the program: before, the publication of
     * the program tells them. Publishing it again changes nothing.
     */
    public function publishWeek(ProgramWeek $week): void
    {
        $wasPublished = $week->isPublished();
        // Saved together, as in publish().
        $this->entityManager->wrapInTransaction(function () use ($week, $wasPublished): void {
            $week->publish();
            $this->entityManager->flush();
            if (!$wasPublished && $week->getProgram()->isActive()) {
                $this->tellAthlete($week->getProgram(), $week->getNumber());
            }
        });
    }

    /**
     * Stores the day's own fields (name, suggested weekday) as the day form set them. Access is the
     * caller's (ProgramVoter EDIT on the day's program).
     */
    public function saveDay(ProgramDay $day): void
    {
        $this->entityManager->persist($day);
        $this->entityManager->flush();
    }

    /**
     * Stores the prescription of a program exercise as its form set it. Access is the caller's
     * (ProgramVoter EDIT on the exercise's program).
     */
    public function savePrescription(ProgramExercise $exercise): void
    {
        $this->entityManager->persist($exercise);
        $this->entityManager->flush();
    }

    /**
     * Appends a day named "Day n" (renamed afterwards).
     */
    public function addDay(ProgramWeek $week): ProgramDay
    {
        $day = $week->addDay($this->translator->trans('program.day.default_name', ['%number%' => $week->getDays()->count() + 1]));
        $this->entityManager->flush();

        return $day;
    }

    public function duplicateDay(ProgramDay $day): ProgramDay
    {
        $copy = $day->getWeek()->duplicateDay($day);
        $this->entityManager->flush();

        return $copy;
    }

    /**
     * @param int $offset -1 = one place earlier, +1 = one place later
     */
    public function moveDay(ProgramDay $day, int $offset): void
    {
        $day->getWeek()->moveDay($day, $offset);
        $this->entityManager->flush();
    }

    /**
     * @throws \DomainException when the day was already played (key program.day.remove.played): its sessions
     *                          keep it (RESTRICT)
     */
    public function removeDay(ProgramDay $day): void
    {
        // The lock of the athlete's session launches: a session cannot start between the check and the delete.
        $lock = $this->lockFactory->createLock(WorkoutSessionRecorder::lockName($day->getWeek()->getProgram()->getAthlete()));
        $lock->acquire(true);

        try {
            if ($this->workoutSessionRepository->existsForDay($day)) {
                throw new \DomainException('program.day.remove.played');
            }

            $day->getWeek()->removeDay($day);
            $this->entityManager->flush();
        } finally {
            $lock->release();
        }
    }

    /**
     * Appends a library exercise to the day (next letter); its target muscle is the exercise's own.
     *
     * It starts valid and common (DEFAULT_*): reps are required (or AMRAP), and a rest of 0 means
     * "go straight to the next exercise", a choice the author makes, never a forgotten field.
     */
    public function addExercise(ProgramDay $day, Exercise $exercise): ProgramExercise
    {
        $programExercise = $day->addExercise($exercise);
        $programExercise->getPrescription()
            ->setSets(self::DEFAULT_SETS)
            ->setReps(...self::DEFAULT_REPS)
            ->setRestSeconds(self::DEFAULT_REST_SECONDS);
        $this->entityManager->flush();

        return $programExercise;
    }

    /**
     * @param int $offset -1 = one place earlier, +1 = one place later
     */
    public function moveExercise(ProgramExercise $exercise, int $offset): void
    {
        $exercise->getDay()->moveExercise($exercise, $offset);
        $this->entityManager->flush();
    }

    /**
     * @param list<ProgramExercise> $order the day's exercises in their new order (drag and drop)
     */
    public function reorderExercises(ProgramDay $day, array $order): void
    {
        $day->reorderExercises($order);
        $this->entityManager->flush();
    }

    /**
     * Links consecutive exercises of the day into one block (§5.6).
     *
     * @param list<ProgramExercise> $exercises
     *
     * @throws \DomainException when they are not consecutive exercises of the day, or the technique is no block technique
     */
    public function groupExercises(ProgramDay $day, array $exercises, ?SetTechnique $technique = null): void
    {
        $day->groupExercises($exercises, $technique);
        $this->entityManager->flush();
    }

    public function ungroupExercise(ProgramExercise $exercise): void
    {
        $exercise->getDay()->ungroupExercise($exercise);
        $this->entityManager->flush();
    }

    /**
     * Undoes the whole block the exercise belongs to.
     */
    public function ungroupBlock(ProgramExercise $exercise): void
    {
        $exercise->getDay()->ungroupBlock($exercise);
        $this->entityManager->flush();
    }

    /**
     * @throws \DomainException when the technique is no block technique, or the exercise is in no block
     */
    public function setBlockTechnique(ProgramExercise $exercise, SetTechnique $technique): void
    {
        $exercise->getDay()->setBlockTechnique($exercise, $technique);
        $this->entityManager->flush();
    }

    /**
     * @return RemovedExercise what restoreExercise() needs to undo the removal
     */
    public function removeExercise(ProgramExercise $exercise): RemovedExercise
    {
        $removed = new RemovedExercise((int) $exercise->getExercise()->getId(), $exercise->getPosition(), $exercise->getPrescription()->toArray());
        $exercise->getDay()->removeExercise($exercise);
        $this->entityManager->flush();

        return $removed;
    }

    /**
     * Undoes a removal: the exercise comes back at its letter with its prescription. Null when its
     * library exercise is gone in the meantime.
     */
    public function restoreExercise(ProgramDay $day, RemovedExercise $removed): ?ProgramExercise
    {
        $exercise = $this->entityManager->find(Exercise::class, $removed->exerciseId);
        if (null === $exercise) {
            return null;
        }

        $programExercise = $day->insertExercise($exercise, $removed->position, Prescription::fromArray($removed->prescription));
        $this->entityManager->flush();

        return $programExercise;
    }

    /**
     * Not whoever writes their own program: they have just published it.
     */
    private function tellAthlete(Program $program, ?int $weekNumber = null): void
    {
        if (!$program->isAuthoredBy($program->getAthlete())) {
            $this->messageBus->dispatch(new PublicationNotice((int) $program->getId(), $weekNumber));
        }
    }
}
