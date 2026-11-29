<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Program;
use App\Entity\ProgramWeek;
use App\Entity\User;
use App\Enum\FlashType;
use App\Security\Voter\ProgramVoter;
use App\Service\ProgramEditor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
 * Live Components (ProgramForm, ProgramDays), which save through their own requests.
 */
#[Route('/programs', name: 'app_program_')]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramController extends AbstractController
{
    /** One token per kind of form: the program comes from the route, ProgramVoter decides. */
    private const string ARCHIVE_TOKEN_ID = 'archive-program';
    private const string DUPLICATE_TOKEN_ID = 'duplicate-program';

    public function __construct(
        private readonly ProgramEditor $editor,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('program/index.html.twig', [
            'rows' => $this->editor->rows($user),
            'can_create' => $this->isGranted(ProgramVoter::CREATE),
            'archive_token_id' => self::ARCHIVE_TOKEN_ID,
            'duplicate_token_id' => self::DUPLICATE_TOKEN_ID,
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
     * The editor for its author, a read-only view for its athlete and their coach. One week at a time
     * (?week=n, the last one by default).
     */
    #[Route('/{id<\d+>}', name: 'show', methods: ['GET'])]
    #[IsGranted(ProgramVoter::VIEW, 'program')]
    public function show(Program $program, #[MapQueryParameter] ?int $week = null): Response
    {
        $weeks = $program->getWeeks()->getValues();
        $current = array_find($weeks, static fn (ProgramWeek $w): bool => $w->getNumber() === $week) ?? ($weeks[\count($weeks) - 1] ?? null);

        return $this->render('program/show.html.twig', [
            'program' => $program,
            'weeks' => $weeks,
            'week' => $current,
            'has_days' => null !== $current && !$current->getDays()->isEmpty(),
            'editable' => $this->isGranted(ProgramVoter::EDIT, $program),
            'can_archive' => $this->isGranted(ProgramVoter::ARCHIVE, $program),
            'can_duplicate' => $this->isGranted(ProgramVoter::DUPLICATE, $program),
            'archive_token_id' => self::ARCHIVE_TOKEN_ID,
            'duplicate_token_id' => self::DUPLICATE_TOKEN_ID,
        ]);
    }

    #[Route('/{id<\d+>}/archive', name: 'archive', methods: ['POST'])]
    #[IsCsrfTokenValid(self::ARCHIVE_TOKEN_ID)]
    #[IsGranted(ProgramVoter::ARCHIVE, 'program', message: 'The program is not yours or already archived.')]
    public function archive(Program $program): Response
    {
        $this->editor->archive($program);
        $this->addFlash(FlashType::Info->value, 'program.flash.archived');

        return $this->redirectToRoute('app_program_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/duplicate', name: 'duplicate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DUPLICATE_TOKEN_ID)]
    #[IsGranted(ProgramVoter::DUPLICATE, 'program', message: 'The program is not yours, or no other program may be written.')]
    public function duplicate(Program $program, #[CurrentUser] User $user): Response
    {
        $copy = $this->editor->duplicate($program, $user);
        $this->addFlash(FlashType::Success->value, 'program.flash.duplicated');

        return $this->redirectToRoute('app_program_show', ['id' => $copy->getId()], Response::HTTP_SEE_OTHER);
    }
}
