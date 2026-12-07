<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\FlashType;
use App\Security\Voter\ExerciseVoter;
use App\Service\ExerciseLibrary;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * C5 · Exercise library: filterable table, create, edit, delete when unused. Rights are decided by
 * ExerciseVoter.
 *
 * The screen of whoever manages a library (ExerciseVoter::CREATE): a coach and their private
 * exercises (§6.3), the admin and the global library (§6.4, same screen with full rights). Athletes
 * have no library page in V1, they read the exercises of their program and sessions
 * (ExerciseVoter::VIEW).
 */
#[Route('/exercises', name: 'app_exercise_')]
#[IsGranted(ExerciseVoter::CREATE)]
final class ExerciseController extends AbstractController
{
    /** One token for every delete form: the exercise comes from the route, ExerciseVoter decides. */
    public const string DELETE_TOKEN_ID = 'delete-exercise';

    public function __construct(
        private readonly ExerciseLibrary $library,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** The table is the ExerciseList Live Component, which filters and sorts through its own requests. */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('exercise/index.html.twig', [
            'title' => new TranslatableMessage($this->library->owner($user) instanceof User ? 'exercise.library.title' : 'exercise.library.global_title'),
        ]);
    }

    /** The form is the ExerciseForm Live Component, which saves through its own requests. */
    #[Route('/new', name: 'new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('exercise/new.html.twig');
    }

    #[Route('/{id<\d+>}/edit', name: 'edit', methods: ['GET'])]
    #[IsGranted(ExerciseVoter::EDIT, 'exercise')]
    public function edit(Exercise $exercise): Response
    {
        return $this->render('exercise/edit.html.twig', ['exercise' => $exercise]);
    }

    #[Route('/{id<\d+>}/delete', name: 'delete', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DELETE_TOKEN_ID)]
    #[IsGranted(ExerciseVoter::DELETE, 'exercise', message: 'The exercise is used or not yours.')]
    public function delete(Exercise $exercise): RedirectResponse
    {
        $this->entityManager->remove($exercise);
        $this->entityManager->flush();
        $this->addFlash(FlashType::Destructive->value, 'exercise.flash.deleted');

        return $this->redirectToRoute('app_exercise_index', status: Response::HTTP_SEE_OTHER);
    }
}
