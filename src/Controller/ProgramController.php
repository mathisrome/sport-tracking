<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ProgramFilter;
use App\Entity\Program;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\FlashType;
use App\Repository\UserRepository;
use App\Security\Voter\AthleteVoter;
use App\Security\Voter\ProgramVoter;
use App\Service\ProgramEditor;
use App\Service\ProgramSchedule;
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
 * Programs (§5.3) and C3 · the program editor, the same for a coach (for an athlete or themself) and
 * an athlete writing their own (§4, journeys 1, 4, 5). Rights are decided by ProgramVoter.
 *
 * The list holds the programs the user follows or wrote. A program opens on A2 (show), the way its
 * athlete follows it; its author edits it in C3 (edit), where the general information and the days are
 * Live Components (ProgramForm, ProgramDays), which save through their own requests. The author
 * prepares the weeks one after the other (duplicate, adapt, publish) and publishes the program; its
 * athlete only sees the published weeks (#16).
 */
#[Route('/programs', name: 'app_program_')]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramController extends AbstractController
{
    /** One token per kind of form: the program comes from the route, ProgramVoter decides. */
    public const string ARCHIVE_TOKEN_ID = 'archive-program';
    public const string DUPLICATE_TOKEN_ID = 'duplicate-program';
    public const string PUBLISH_TOKEN_ID = 'publish-program';
    public const string DUPLICATE_WEEK_TOKEN_ID = 'duplicate-week';
    public const string PUBLISH_WEEK_TOKEN_ID = 'publish-week';

    public function __construct(
        private readonly ProgramEditor $editor,
        private readonly ProgramSchedule $schedule,
        private readonly UserRepository $userRepository,
    ) {
    }

    /** The table is the ProgramList Live Component, which filters and sorts through its own requests. */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('program/index.html.twig', [
            'can_create' => $this->isGranted(ProgramVoter::CREATE),
        ]);
    }

    /**
     * The form is the ProgramForm Live Component. An athlete who already wrote their program is told
     * why they cannot write another one. ?athlete=<id> (from a coach's athlete page, C2) chooses who it
     * is for at first; ProgramForm ignores an athlete the user may not write for.
     */
    #[Route('/new', name: 'new', methods: ['GET'])]
    public function new(#[CurrentUser] User $user, #[MapQueryParameter] ?int $athlete = null): Response
    {
        if (!$this->isGranted(ProgramVoter::CREATE)) {
            return $this->render('program/quota_reached.html.twig', [
                'limit' => ProgramVoter::SELF_AUTHORED_LIMIT,
            ], new Response(status: Response::HTTP_FORBIDDEN));
        }

        $athlete = null === $athlete ? null : $this->userRepository->find($athlete);
        $back = $this->back($user, $athlete, new ProgramFilter());

        return $this->render('program/new.html.twig', [
            'athlete' => $athlete,
            'back' => $back,
        ]);
    }

    /**
     * A2 · The program as its athlete follows it, for whoever may see it (its athlete, their coach, its
     * author): the published weeks only (?week=n, the played week by default: the last published one while
     * the current week is not ready), a tab per day and the button that launches it. Its author finds
     * "Edit" there, which opens the editor. The way back is the list it was opened from (back()).
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[IsGranted(ProgramVoter::VIEW, 'program')]
    public function show(Program $program, #[CurrentUser] User $user, #[ValueResolver(ListQueryValueResolver::class)] ProgramFilter $filter, #[MapQueryParameter] ?int $week = null, #[MapQueryParameter] ?int $athlete = null): Response
    {
        $weeks = $program->getPublishedWeeks();
        $played = $this->schedule->playedWeek($program);
        $shown = $this->pickWeek($weeks, $week) ?? $played;
        // The last published week: a draft week is not revealed to the athlete.
        $last = $weeks[\count($weeks) - 1] ?? null;

        return $this->render('program/show.html.twig', [
            'program' => $program,
            'back' => $this->back($user, null === $athlete ? null : $this->userRepository->find($athlete), $filter),
            'weeks' => $weeks,
            'week' => $shown,
            'played_week' => $played,
            'current_week_number' => $this->schedule->currentWeekNumber($program),
            // Weeks can be added past the planned ones: "week 7/7", never "7/6".
            'week_count' => max($program->getPlannedWeeks(), $last instanceof ProgramWeek ? $last->getNumber() : 0),
            ...$this->people($program, $user),
            'can_edit' => $this->isGranted(ProgramVoter::EDIT, $program),
            'can_archive' => $this->isGranted(ProgramVoter::ARCHIVE, $program),
            'can_duplicate' => $this->isGranted(ProgramVoter::DUPLICATE, $program),
            'archive_token_id' => self::ARCHIVE_TOKEN_ID,
            'duplicate_token_id' => self::DUPLICATE_TOKEN_ID,
        ]);
    }

    /**
     * C3 · The editor, for its author, with every week (?week=n, the last one by default).
     */
    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET'])]
    #[IsGranted(ProgramVoter::EDIT, 'program')]
    public function edit(Program $program, #[CurrentUser] User $user, #[ValueResolver(ListQueryValueResolver::class)] ProgramFilter $filter, #[MapQueryParameter] ?int $week = null, #[MapQueryParameter] ?int $athlete = null): Response
    {
        $weeks = $program->getWeeks()->getValues();
        $shown = $this->pickWeek($weeks, $week) ?? ($weeks[\count($weeks) - 1] ?? null);

        return $this->render('program/edit.html.twig', [
            'program' => $program,
            'back' => $this->back($user, null === $athlete ? null : $this->userRepository->find($athlete), $filter),
            'weeks' => $weeks,
            'week' => $shown,
            'played_week' => $this->schedule->playedWeek($program),
            'has_days' => null !== $shown && !$shown->getDays()->isEmpty(),
            ...$this->people($program, $user),
            'can_archive' => $this->isGranted(ProgramVoter::ARCHIVE, $program),
            'can_duplicate' => $this->isGranted(ProgramVoter::DUPLICATE, $program),
            'can_publish' => $this->isGranted(ProgramVoter::PUBLISH, $program),
            'archive_token_id' => self::ARCHIVE_TOKEN_ID,
            'duplicate_token_id' => self::DUPLICATE_TOKEN_ID,
            'publish_token_id' => self::PUBLISH_TOKEN_ID,
            'duplicate_week_token_id' => self::DUPLICATE_WEEK_TOKEN_ID,
            'publish_week_token_id' => self::PUBLISH_WEEK_TOKEN_ID,
        ]);
    }

    /**
     * Draft → Active, once a week is published and while the athlete follows no other program.
     */
    #[Route('/{id<\d+>}/publish', name: 'publish', methods: ['POST'])]
    #[IsCsrfTokenValid(self::PUBLISH_TOKEN_ID)]
    #[IsGranted(ProgramVoter::PUBLISH, 'program', message: 'The program is not yours, or no longer a draft.')]
    public function publish(Program $program, #[CurrentUser] User $user, #[ValueResolver(ListQueryValueResolver::class)] ProgramFilter $filter, #[MapQueryParameter] ?int $athlete = null): RedirectResponse
    {
        try {
            $this->editor->publish($program);
            $this->addFlash(FlashType::Success->value, 'program.flash.published');
        } catch (\DomainException $e) {
            $this->addFlash(FlashType::Destructive->value, $e->getMessage());
        }

        return $this->redirectToEditor($program, null, $user, $athlete, $filter);
    }

    /**
     * A new draft week, copy of week n, shown next to be adapted.
     */
    #[Route('/{id<\d+>}/weeks/{number<\d+>}/duplicate', name: 'week_duplicate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DUPLICATE_WEEK_TOKEN_ID)]
    #[IsGranted(ProgramVoter::EDIT, 'program', message: 'The program is not yours, or archived.')]
    public function duplicateWeek(Program $program, int $number, #[CurrentUser] User $user, #[ValueResolver(ListQueryValueResolver::class)] ProgramFilter $filter, #[MapQueryParameter] ?int $athlete = null): RedirectResponse
    {
        $copy = $this->editor->duplicateWeek($this->week($program, $number));
        $this->addFlash(FlashType::Success->value, 'program.flash.week_duplicated');

        return $this->redirectToEditor($program, $copy->getNumber(), $user, $athlete, $filter);
    }

    #[Route('/{id<\d+>}/weeks/{number<\d+>}/publish', name: 'week_publish', methods: ['POST'])]
    #[IsCsrfTokenValid(self::PUBLISH_WEEK_TOKEN_ID)]
    #[IsGranted(ProgramVoter::EDIT, 'program', message: 'The program is not yours, or archived.')]
    public function publishWeek(Program $program, int $number, #[CurrentUser] User $user, #[ValueResolver(ListQueryValueResolver::class)] ProgramFilter $filter, #[MapQueryParameter] ?int $athlete = null): RedirectResponse
    {
        $this->editor->publishWeek($this->week($program, $number));
        $this->addFlash(FlashType::Success->value, 'program.flash.week_published');

        return $this->redirectToEditor($program, $number, $user, $athlete, $filter);
    }

    /**
     * Back to the program list, with the filters and order it was archived from (ProgramList::getListQuery()),
     * read back through ProgramFilter.
     */
    #[Route('/{id<\d+>}/archive', name: 'archive', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ARCHIVE_TOKEN_ID)]
    #[IsGranted(ProgramVoter::ARCHIVE, 'program', message: 'The program is not yours or already archived.')]
    public function archive(Program $program, #[ValueResolver(ListQueryValueResolver::class)] ProgramFilter $filter): RedirectResponse
    {
        $this->editor->archive($program);
        $this->addFlash(FlashType::Info->value, 'program.flash.archived');

        return $this->redirectToRoute('app_program_index', $filter->toQuery(), Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/duplicate', name: 'duplicate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DUPLICATE_TOKEN_ID)]
    #[IsGranted(ProgramVoter::DUPLICATE, 'program', message: 'The program is not yours, or no other program may be written.')]
    public function duplicate(Program $program, #[CurrentUser] User $user): RedirectResponse
    {
        $copy = $this->editor->duplicate($program, $user);
        $this->addFlash(FlashType::Success->value, 'program.flash.duplicated');

        return $this->redirectToRoute('app_program_edit', ['id' => $copy->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * Where a program's page leads back to: the page of the athlete it was opened from (?athlete=<id>, C2),
     * if the viewer may see it, else the list with its filters. `query` keeps it from one page of the program to the next.
     *
     * @return array{athlete: ?User, url: string, query: array<string, int|string>}
     */
    private function back(User $viewer, ?User $athlete, ProgramFilter $filter): array
    {
        if ($athlete instanceof User && $athlete !== $viewer && $this->isGranted(AthleteVoter::VIEW, $athlete)) {
            return [
                'athlete' => $athlete,
                'url' => $this->generateUrl('app_coaching_athlete_show', ['id' => $athlete->getId()]),
                'query' => ['athlete' => (int) $athlete->getId()],
            ];
        }

        return ['athlete' => null, 'url' => $this->generateUrl('app_program_index', $filter->toQuery()), 'query' => $filter->toQuery()];
    }

    /** The editor again after one of its actions, still knowing where it was opened from (back()). */
    private function redirectToEditor(Program $program, ?int $week, User $viewer, ?int $athlete, ProgramFilter $filter): RedirectResponse
    {
        $back = $this->back($viewer, null === $athlete ? null : $this->userRepository->find($athlete), $filter);
        $parameters = [...$back['query'], 'id' => $program->getId()];
        if (null !== $week) {
            $parameters['week'] = $week;
        }

        return $this->redirectToRoute('app_program_edit', $parameters, Response::HTTP_SEE_OTHER);
    }

    /**
     * The header's people (program/_people.html.twig): the athlete's coach for this program is its author,
     * unless the athlete wrote it; a coach who deleted their account is shown as such.
     *
     * @return array{coach: ?User, coach_deleted: bool, viewer_is_athlete: bool}
     */
    private function people(Program $program, User $viewer): array
    {
        return [
            'coach' => $program->isAuthoredBy($program->getAthlete()) ? null : $program->getAuthor(),
            'coach_deleted' => !$program->getAuthor() instanceof User,
            'viewer_is_athlete' => $program->getAthlete() === $viewer,
        ];
    }

    /**
     * @param list<ProgramWeek> $weeks
     */
    private function pickWeek(array $weeks, ?int $number): ?ProgramWeek
    {
        return null === $number ? null : array_find($weeks, static fn (ProgramWeek $w): bool => $w->getNumber() === $number);
    }

    private function week(Program $program, int $number): ProgramWeek
    {
        return $program->getWeek($number) ?? throw $this->createNotFoundException(\sprintf('The program has no week %d.', $number));
    }
}
