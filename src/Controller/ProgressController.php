<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * A7 · The athlete's own progression, exercise by exercise: the AthleteProgress Live Component, which
 * their coach finds in the "Progression" tab of the athlete's page (Coaching\AthleteController).
 */
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgressController extends AbstractController
{
    #[Route('/progress', name: 'app_progress', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('progress/index.html.twig');
    }
}
