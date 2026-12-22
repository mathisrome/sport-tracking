<?php

declare(strict_types=1);

namespace App\Controller\Coaching;

use App\Entity\User;
use App\Service\CoachDashboardProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * C1 · Coach dashboard: the coach's active athletes and the latest sessions they completed.
 */
#[Route('/coaching', name: 'app_coaching_')]
#[IsGranted(User::ROLE_COACH)]
final class DashboardController extends AbstractController
{
    public function __construct(
        private readonly CoachDashboardProvider $dashboardProvider,
    ) {
    }

    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function index(#[CurrentUser] User $coach): Response
    {
        return $this->render('coaching/dashboard.html.twig', ['dashboard' => $this->dashboardProvider->for($coach)]);
    }
}
