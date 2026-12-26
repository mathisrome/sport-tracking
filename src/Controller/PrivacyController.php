<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;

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
        #[MapQueryParameter] ?string $from = null,
        #[MapQueryParameter(filter: \FILTER_VALIDATE_REGEXP, flags: \FILTER_NULL_ON_FAILURE, options: ['regexp' => '/^[0-9a-f]{64}$/D'])] ?string $invitation = null,
    ): Response {
        return $this->render('privacy/show.html.twig', [
            'controller' => $controller,
            'contact' => $contact,
            'back' => $this->back($from, $invitation),
        ]);
    }

    /**
     * The page it was opened from: the invitation being answered, the consent question, the profile or the login page.
     *
     * @return array{url: string, label: string}
     */
    private function back(?string $from, ?string $invitation): array
    {
        return match (true) {
            null !== $invitation => ['url' => $this->generateUrl('app_invitation_show', ['token' => $invitation]), 'label' => 'invitation.title'],
            !$this->getUser() instanceof UserInterface => ['url' => $this->generateUrl('app_login'), 'label' => 'security.login.title'],
            'health-data' === $from => ['url' => $this->generateUrl('app_health_data'), 'label' => 'health_data.title'],
            // The question was itself opened from the profile: it still leads back there.
            'profile-health-data' === $from => ['url' => $this->generateUrl('app_health_data', ['from' => 'profile']), 'label' => 'health_data.title'],
            default => ['url' => $this->generateUrl('app_profile'), 'label' => 'profile.title'],
        };
    }
}
