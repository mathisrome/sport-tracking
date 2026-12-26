<?php

declare(strict_types=1);

namespace App\Controller\Coaching;

use App\Dto\AthleteFilter;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\FlashType;
use App\Repository\CoachAthleteRepository;
use App\Security\Voter\AthleteVoter;
use App\Security\Voter\CoachAthleteVoter;
use App\Security\Voter\ProgramVoter;
use App\Service\CoachingInvitations;
use App\ValueResolver\ListQueryValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * C6 · My athletes: the coach's athletes and unanswered invitations, invite by email, remove an
 * athlete or cancel an invitation. C2 · An athlete's page: their programs, their sessions, how they felt
 * before them and their progression.
 */
#[Route('/coaching/athletes', name: 'app_coaching_athlete_')]
#[IsGranted(User::ROLE_COACH)]
final class AthleteController extends AbstractController
{
    /** One token for every "end" form: the link comes from the route, CoachAthleteVoter decides. */
    public const string END_TOKEN_ID = 'end-coach-athlete';

    /** The tabs of an athlete's page (?tab=), the first one by default. */
    public const array TABS = ['programs', 'sessions', 'wellness', 'progress'];

    public function __construct(
        private readonly CoachingInvitations $invitations,
        private readonly CoachAthleteRepository $coachAthleteRepository,
    ) {
    }

    /** The athletes are the AthleteList Live Component, which searches and sorts through its own requests. */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(#[CurrentUser] User $coach): Response
    {
        return $this->renderList($coach);
    }

    /**
     * The same lists, with the invite form in a sheet over them (docs/DESIGN.md, "Navigation by
     * device"): the InvitationForm Live Component, which sends through its own requests.
     */
    #[Route('/invite', name: 'invite', methods: ['GET'])]
    public function invite(#[CurrentUser] User $coach, #[ValueResolver(ListQueryValueResolver::class)] AthleteFilter $filter): Response
    {
        return $this->renderList($coach, ['form_open' => true, 'list_query' => $filter->toQuery()]);
    }

    /**
     * C2 · One of the coach's athletes: a tab for their programs (ProgramList for that athlete, with
     * "New program" for them and duplicate on the rows the coach wrote), one for their sessions
     * (WorkoutSessionList), one for how they felt before them (AthleteWellness) and one for their progression
     * (AthleteProgress). Another coach's athlete, or a former one, answers 403.
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[IsGranted(AthleteVoter::VIEW, 'athlete', message: 'You do not coach this athlete.')]
    public function show(
        User $athlete,
        #[MapQueryParameter] ?string $tab = null,
        #[MapQueryParameter(name: 'session_status')] ?string $sessionStatus = null,
        #[MapQueryParameter] ?string $exercise = null,
    ): Response {
        // The tab the user opened is in the URL (tab_url_controller.js); without it, a link to a filtered
        // session list (?session_status=) or to an exercise (?exercise=) opens on its tab.
        $tab ??= match (true) {
            null !== $sessionStatus => 'sessions',
            null !== $exercise => 'progress',
            default => null,
        };

        return $this->render('coaching/athlete/show.html.twig', [
            'athlete' => $athlete,
            'link' => $this->coachAthleteRepository->findActiveForAthlete($athlete),
            'tab' => \in_array($tab, self::TABS, true) ? $tab : self::TABS[0],
            'can_create_program' => $this->isGranted(ProgramVoter::CREATE, $athlete),
        ]);
    }

    /**
     * Back to "My athletes", with the search and order of the athlete list (AthleteList::getListQuery()),
     * read back through AthleteFilter.
     */
    #[Route('/{id<\d+>}/end', name: 'end', methods: ['POST'])]
    #[IsCsrfTokenValid(self::END_TOKEN_ID)]
    #[IsGranted(CoachAthleteVoter::END, 'link', message: 'The link is not yours or has already ended.')]
    public function end(CoachAthlete $link, #[ValueResolver(ListQueryValueResolver::class)] AthleteFilter $filter): RedirectResponse
    {
        $message = match (true) {
            $link->isActive() => 'coaching.athletes.flash.removed',
            $link->isExpired() => 'coaching.athletes.flash.invitation_removed',
            default => 'coaching.athletes.flash.invitation_cancelled',
        };
        $this->invitations->end($link);
        $this->addFlash(FlashType::Info->value, $message);

        return $this->redirectToRoute('app_coaching_athlete_index', $filter->toQuery(), Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array{form_open?: bool, list_query?: array<string, string>} $sheet
     */
    private function renderList(User $coach, array $sheet = []): Response
    {
        return $this->render('coaching/athlete/index.html.twig', $sheet + [
            'invitations' => $this->coachAthleteRepository->findPendingForCoach($coach),
            'end_token_id' => self::END_TOKEN_ID,
            'form_open' => false,
        ]);
    }
}
