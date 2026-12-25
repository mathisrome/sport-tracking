<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\WorkoutSessionStatus;
use App\Repository\WorkoutSessionRepository;
use App\Security\Voter\AthleteVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * C2 · An athlete's sessions their coach may read (launched since they coach them, on a program they wrote),
 * the latest first, filtered by status as it changes (template:
 * components/WorkoutSessionList.html.twig). The status is in the URL (?session_status=, apart from the
 * program list's ?status= on the same page), kept on reload.
 *
 * Its requests go to /_components: $athlete is not writable (its checksum stops a client from swapping
 * it) and is checked again by AthleteVoter on each render, so only their active coach sees the list.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_COACH)]
final class WorkoutSessionList extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public User $athlete;

    /** Null (or an unknown value in the URL) = every status. */
    #[LiveProp(writable: true, url: new UrlMapping(as: 'session_status'))]
    public ?WorkoutSessionStatus $status = null;

    public function __construct(
        private readonly WorkoutSessionRepository $workoutSessionRepository,
    ) {
    }

    /**
     * @return list<WorkoutSession>
     */
    public function getSessions(): array
    {
        $this->denyAccessUnlessGranted(AthleteVoter::VIEW, $this->athlete);

        $coach = $this->getUser();
        \assert($coach instanceof User);

        return $this->workoutSessionRepository->findForCoach($coach, $this->athlete, $this->status);
    }

    /** A status hides sessions: "no match" instead of "no session yet". */
    public function isFiltered(): bool
    {
        return $this->status instanceof WorkoutSessionStatus;
    }

    /**
     * @return list<WorkoutSessionStatus>
     */
    public function getStatuses(): array
    {
        return WorkoutSessionStatus::cases();
    }
}
