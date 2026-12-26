<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\TodayWorkoutProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HomeController extends AbstractController
{
    /**
     * For an athlete (a coach and an admin included), the session to resume or the next day to launch, their week and
     * their last session; for a coach and the admin, the way to their own work. Whoever trains is first asked, once,
     * whether the app may keep their health data (HealthDataController).
     */
    #[Route('/', name: 'app_home', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(#[CurrentUser] User $user, TodayWorkoutProvider $todayWorkoutProvider): Response
    {
        if ($this->isGranted(User::ROLE_ATHLETE) && !$user->getHealthDataConsentAnsweredAt() instanceof \DateTimeImmutable) {
            return $this->redirectToRoute('app_health_data');
        }

        return $this->render('home/index.html.twig', [
            'today' => $this->isGranted(User::ROLE_ATHLETE) ? $todayWorkoutProvider->for($user) : null,
            // A coach's and the admin's own work, reached from the first screen.
            'show_coaching' => $this->isGranted(User::ROLE_COACH),
            'show_admin' => $this->isGranted(User::ROLE_ADMIN),
            'start_token_id' => WorkoutSessionController::START_TOKEN_ID,
        ]);
    }
}
