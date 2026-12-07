<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Program;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\FlashType;
use App\Security\Voter\ProgramVoter;
use App\Service\ProgramEditor;
use App\Service\ProgramSchedule;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Programs (§5.3) and C3 · the program editor, the same for a coach (for an athlete or themself) and
 * an athlete writing their own (§4, journeys 1, 4, 5). Rights are decided by ProgramVoter.
 *
 * The list holds the programs the user follows or wrote. The general information and the days are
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
     * why they cannot write another one.
     */
    #[Route('/new', name: 'new', methods: ['GET'])]
    public function new(): Response
    {
        if (!$this->isGranted(ProgramVoter::CREATE)) {
            return $this->render('program/quota_reached.html.twig', [
                'limit' => ProgramVoter::SELF_AUTHORED_LIMIT,
            ], new Response(status: Response::HTTP_FORBIDDEN));
        }

        return $this->render('program/new.html.twig');
    }

    /**
     * The editor for its author, with every week (?week=n, the last one by default). A read-only view
     * for its athlete and their coach, of the published weeks only (?week=n, the played week by default:
     * the last published one while the current week is not ready).
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[IsGranted(ProgramVoter::VIEW, 'program')]
    public function show(Program $program, #[MapQueryParameter] ?int $week = null): Response
    {
        $editable = $this->isGranted(ProgramVoter::EDIT, $program);
        $weeks = $editable ? $program->getWeeks()->getValues() : $program->getPublishedWeeks();
        $played = $this->schedule->playedWeek($program);
        $default = $editable ? ($weeks[\count($weeks) - 1] ?? null) : $played;
        $current = array_find($weeks, static fn (ProgramWeek $w): bool => $w->getNumber() === $week) ?? $default;

        return $this->render('program/show.html.twig', [
            'program' => $program,
            'weeks' => $weeks,
            'week' => $current,
            'played_week' => $played,
            'current_week_number' => $this->schedule->currentWeekNumber($program),
            'has_days' => null !== $current && !$current->getDays()->isEmpty(),
            'editable' => $editable,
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
    public function publish(Program $program): RedirectResponse
    {
        try {
            $this->editor->publish($program);
            $this->addFlash(FlashType::Success->value, 'program.flash.published');
        } catch (\DomainException $e) {
            $this->addFlash(FlashType::Destructive->value, $e->getMessage());
        }

        return $this->redirectToRoute('app_program_show', ['id' => $program->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * A new draft week, copy of week n, shown next to be adapted.
     */
    #[Route('/{id<\d+>}/weeks/{number<\d+>}/duplicate', name: 'week_duplicate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DUPLICATE_WEEK_TOKEN_ID)]
    #[IsGranted(ProgramVoter::EDIT, 'program', message: 'The program is not yours, or archived.')]
    public function duplicateWeek(Program $program, int $number): RedirectResponse
    {
        $copy = $this->editor->duplicateWeek($this->week($program, $number));
        $this->addFlash(FlashType::Success->value, 'program.flash.week_duplicated');

        return $this->redirectToRoute('app_program_show', ['id' => $program->getId(), 'week' => $copy->getNumber()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/weeks/{number<\d+>}/publish', name: 'week_publish', methods: ['POST'])]
    #[IsCsrfTokenValid(self::PUBLISH_WEEK_TOKEN_ID)]
    #[IsGranted(ProgramVoter::EDIT, 'program', message: 'The program is not yours, or archived.')]
    public function publishWeek(Program $program, int $number): RedirectResponse
    {
        $this->editor->publishWeek($this->week($program, $number));
        $this->addFlash(FlashType::Success->value, 'program.flash.week_published');

        return $this->redirectToRoute('app_program_show', ['id' => $program->getId(), 'week' => $number], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/archive', name: 'archive', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ARCHIVE_TOKEN_ID)]
    #[IsGranted(ProgramVoter::ARCHIVE, 'program', message: 'The program is not yours or already archived.')]
    public function archive(Program $program): RedirectResponse
    {
        $this->editor->archive($program);
        $this->addFlash(FlashType::Info->value, 'program.flash.archived');

        return $this->redirectToRoute('app_program_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/duplicate', name: 'duplicate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DUPLICATE_TOKEN_ID)]
    #[IsGranted(ProgramVoter::DUPLICATE, 'program', message: 'The program is not yours, or no other program may be written.')]
    public function duplicate(Program $program, #[CurrentUser] User $user): RedirectResponse
    {
        $copy = $this->editor->duplicate($program, $user);
        $this->addFlash(FlashType::Success->value, 'program.flash.duplicated');

        return $this->redirectToRoute('app_program_show', ['id' => $copy->getId()], Response::HTTP_SEE_OTHER);
    }

    private function week(Program $program, int $number): ProgramWeek
    {
        return $program->getWeek($number) ?? throw $this->createNotFoundException(\sprintf('The program has no week %d.', $number));
    }
}
