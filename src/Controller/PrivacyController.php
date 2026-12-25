<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the app keeps about its users, why, for how long and who sees it (GDPR, art. 13). Public: it is read before
 * creating an account. Who answers for the data comes from the server's environment (docs/production.md).
 */
final class PrivacyController extends AbstractController
{
    #[Route('/privacy', name: 'app_privacy', methods: ['GET'])]
    public function show(
        #[Autowire(env: 'default::PRIVACY_CONTROLLER')] ?string $controller,
        #[Autowire(env: 'default::PRIVACY_CONTACT')] ?string $contact,
    ): Response {
        return $this->render('privacy/show.html.twig', ['controller' => $controller, 'contact' => $contact]);
    }
}
