<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ExerciseFilter;
use App\Entity\Exercise;
use App\Enum\FlashType;
use App\Security\Voter\ExerciseVoter;
use App\Service\ExerciseLibrary;
use App\ValueResolver\ListQueryValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * C5 · Exercise library: filterable table, create, edit, delete when unused. Rights are decided by
 * ExerciseVoter.
 *
 * The screen of a coach (ExerciseVoter::CREATE) and their private exercises (§6.3), with the global
 * library, which an admin manages from here too (§6.4). Athletes
 * have no library page in V1, they read the exercises of their program and sessions
 * (ExerciseVoter::VIEW).
 *
 * The form and the delete come back to the table with its filters and order, passed in the query
 * (?q=&muscle=…, ExerciseList::getListQuery()) and read back through ExerciseFilter: only the known
 * filters, never a URL taken from the request.
 */
#[Route('/exercises', name: 'app_exercise_')]
#[IsGranted(ExerciseVoter::CREATE)]
final class ExerciseController extends AbstractController
{
    /** One token for every delete form: the exercise comes from the route, ExerciseVoter decides. */
    public const string DELETE_TOKEN_ID = 'delete-exercise';

    public function __construct(
        private readonly ExerciseLibrary $library,
    ) {
    }

    /** The table is the ExerciseList Live Component, which filters and sorts through its own requests. */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('exercise/index.html.twig');
    }

    /** The form is the ExerciseForm Live Component, which saves through its own requests. */
    #[Route('/new', name: 'new', methods: ['GET'])]
    public function new(#[ValueResolver(ListQueryValueResolver::class)] ExerciseFilter $filter): Response
    {
        return $this->render('exercise/new.html.twig', ['list_query' => $filter->toQuery()]);
    }

    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET'])]
    #[IsGranted(ExerciseVoter::EDIT, 'exercise')]
    public function edit(Exercise $exercise, #[ValueResolver(ListQueryValueResolver::class)] ExerciseFilter $filter): Response
    {
        return $this->render('exercise/edit.html.twig', ['exercise' => $exercise, 'list_query' => $filter->toQuery()]);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DELETE_TOKEN_ID)]
    #[IsGranted(ExerciseVoter::DELETE, 'exercise', message: 'The exercise is used or not yours.')]
    public function delete(Exercise $exercise, #[ValueResolver(ListQueryValueResolver::class)] ExerciseFilter $filter): RedirectResponse
    {
        $this->library->delete($exercise);
        $this->addFlash(FlashType::Destructive->value, 'exercise.flash.deleted');

        return $this->redirectToRoute('app_exercise_index', $filter->toQuery(), Response::HTTP_SEE_OTHER);
    }
}
