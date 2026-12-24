<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SessionHistoryFilter;
use App\Dto\SessionHistoryWeek;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\WorkoutSessionStatus;
use App\Service\SessionHistoryProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A6 · The logged-in athlete's sessions by week (App\Service\SessionHistoryProvider), the latest first, filtered
 * by status and by program as they change (template: components/SessionHistory.html.twig). The filters are in the
 * URL (?status=&program=), kept on reload and by the pages of the sessions opened from it.
 *
 * Its requests go to /_components: the sessions are always the logged-in user's, so a program id typed by
 * hand never shows anyone else's.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class SessionHistory extends AbstractController
{
    use DefaultActionTrait;

    /** Null (or an unknown value in the URL) = every status. */
    #[LiveProp(writable: true, url: true)]
    public ?WorkoutSessionStatus $status = null;

    /** The id of a program; null = every program. */
    #[LiveProp(writable: true, url: true)]
    public ?int $program = null;

    public function __construct(
        private readonly SessionHistoryProvider $provider,
    ) {
    }

    /**
     * @return list<SessionHistoryWeek>
     */
    public function getWeeks(): array
    {
        return $this->provider->weeks($this->athlete(), $this->filter());
    }

    /**
     * @return list<Program>
     */
    public function getPrograms(): array
    {
        return $this->provider->programs($this->athlete());
    }

    /**
     * @return list<WorkoutSessionStatus>
     */
    public function getStatuses(): array
    {
        return WorkoutSessionStatus::cases();
    }

    public function isFiltered(): bool
    {
        return $this->filter()->isFiltered();
    }

    /**
     * The filters as a URL query, for the sessions opened from the list: they lead back to it as it was.
     *
     * @return array<string, string>
     */
    public function getListQuery(): array
    {
        return $this->filter()->toQuery();
    }

    private function filter(): SessionHistoryFilter
    {
        // Text typed in the URL reads as 0, which is no program: dropped, like an unknown status.
        return new SessionHistoryFilter($this->status, $this->program > 0 ? $this->program : null);
    }

    /**
     * ROLE_ATHLETE is required, so a user is always logged in.
     */
    private function athlete(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw $this->createAccessDeniedException();
    }
}
