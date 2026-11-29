<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\FlashType;
use App\Enum\Muscle;
use App\Exercise\ExerciseFilter;
use App\Exercise\ExerciseLibrary;
use App\Security\Voter\ExerciseVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\Normalizer\BackedEnumNormalizer;

/**
 * C5 · Exercise library: filterable table, create, edit, delete when unused. Rights are decided by
 * ExerciseVoter (the admin screen on the global library is #10).
 *
 * A coach screen (§6.3): athletes have no library page in V1, they read the exercises of their
 * program and sessions (ExerciseVoter::VIEW).
 */
#[Route('/exercises', name: 'app_exercise_')]
#[IsGranted(User::ROLE_COACH)]
final class ExerciseController extends AbstractController
{
    /** One token for every delete form: the exercise comes from the route, ExerciseVoter decides. */
    private const string DELETE_TOKEN_ID = 'delete-exercise';

    public function __construct(
        private readonly ExerciseLibrary $library,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(
        // An empty <select> option submits "", meaning "all": read it as null instead of a 404.
        #[MapQueryString(serializationContext: [BackedEnumNormalizer::ALLOW_INVALID_VALUES => true])]
        ExerciseFilter $filter = new ExerciseFilter(),
        #[CurrentUser] ?User $user = null,
    ): Response {
        return $this->render('exercise/index.html.twig', [
            'filter' => $filter,
            'rows' => $this->library->rows($this->coach($user), $filter),
            'muscles' => Muscle::cases(),
            'scopes' => ExerciseScope::cases(),
            'delete_token_id' => self::DELETE_TOKEN_ID,
        ]);
    }

    /** The form is the ExerciseForm Live Component, which saves through its own requests. */
    #[Route('/new', name: 'new', methods: ['GET'])]
    #[IsGranted(ExerciseVoter::CREATE)]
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
    public function delete(Exercise $exercise): Response
    {
        $this->entityManager->remove($exercise);
        $this->entityManager->flush();
        $this->addFlash(FlashType::Destructive->value, 'exercise.flash.deleted');

        return $this->redirectToRoute('app_exercise_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * The route requires ROLE_COACH, so a user is always logged in.
     */
    private function coach(?User $user): User
    {
        return $user ?? throw $this->createAccessDeniedException();
    }
}
