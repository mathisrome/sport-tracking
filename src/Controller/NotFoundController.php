<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final class NotFoundController extends AbstractController
{
    /**
     * Last route, matching any URL no other route matches. Symfony's router answers an unknown URL
     * before the security firewall runs, so its error page would see no logged-in user and lose the
     * sidebar: matching the URL here lets the firewall load the user, then the 404 page renders.
     * Side effect: a GET on a POST-only route is now a 404 instead of a 405.
     */
    #[Route('/{path}', name: 'app_not_found', requirements: ['path' => Requirement::CATCH_ALL], methods: ['GET'], priority: -1000)]
    public function __invoke(): Response
    {
        throw $this->createNotFoundException();
    }
}
