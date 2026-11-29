<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ProgramData;
use App\Dto\ProgramRow;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Repository\CoachAthleteRepository;
use App\Repository\ProgramRepository;
use App\Security\Voter\ProgramVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * C3 · Program editor, the same for a coach (for an athlete or themself) and an athlete writing their
 * own program (§4, journeys 1, 4, 5). Rights are checked by the callers (ProgramVoter).
 */
final readonly class ProgramEditor
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CoachAthleteRepository $coachAthleteRepository,
        private ProgramRepository $programRepository,
        private AuthorizationCheckerInterface $authorizationChecker,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * The programs the user follows or wrote and may still see, with the actions they are allowed.
     *
     * @return list<ProgramRow>
     */
    public function rows(User $user): array
    {
        return array_map(fn (Program $program): ProgramRow => new ProgramRow(
            (int) $program->getId(),
            $program->getName(),
            $program->getAthlete() === $user ? null : $program->getAthlete()->getDisplayName(),
            $program->isAuthoredBy($user) ? null : $program->getAuthor()->getDisplayName(),
            $program->getStatus(),
            $program->getStartDate(),
            $program->getPlannedWeeks(),
            $this->authorizationChecker->isGranted(ProgramVoter::EDIT, $program),
            $this->authorizationChecker->isGranted(ProgramVoter::ARCHIVE, $program),
            $this->authorizationChecker->isGranted(ProgramVoter::DUPLICATE, $program),
        ), array_values(array_filter(
            $this->programRepository->findForUser($user),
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

        return [$author, ...array_map(static fn ($link): User => $link->getAthlete() ?? throw new \LogicException('An active link has an athlete.'), $this->coachAthleteRepository->findActiveForCoach($author))];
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

    public function removeDay(ProgramDay $day): void
    {
        $day->getWeek()->removeDay($day);
        $this->entityManager->flush();
    }
}
