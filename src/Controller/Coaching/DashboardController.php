<?php

declare(strict_types=1);

namespace App\Controller\Coaching;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * C1 · Coach dashboard (placeholder until the coaching features land).
 */
#[Route('/coaching', name: 'app_coaching_')]
#[IsGranted(User::ROLE_COACH)]
final class DashboardController extends AbstractController
{
    #[Route('', name: 'dashboard', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('coaching/dashboard.html.twig');
    }
}
