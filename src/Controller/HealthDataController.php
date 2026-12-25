<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\FlashType;
use App\Service\HealthDataConsent;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Whether the app may keep the athlete's health data (HealthDataConsent): asked once, from the home page
 * (HomeController), then changed from their profile.
 */
#[Route('/health-data', name: 'app_')]
#[IsGranted(User::ROLE_ATHLETE)]
final class HealthDataController extends AbstractController
{
    public const string TOKEN_ID = 'health-data-consent';

    public function __construct(
        private readonly HealthDataConsent $consent,
    ) {
    }

    #[Route('', name: 'health_data', methods: ['GET'])]
    public function show(#[CurrentUser] User $user, #[MapQueryParameter] ?string $from = null): Response
    {
        return $this->render('health_data/show.html.twig', [
            'given' => $user->hasHealthDataConsent(),
            // Null the first time: the question then comes before the home page.
            'answered_at' => $user->getHealthDataConsentAnsweredAt(),
            'from' => $from,
            'back_to_profile' => 'app_profile' === $this->backRoute($user, $from),
            'has_data' => $this->consent->hasData($user),
            'token_id' => self::TOKEN_ID,
        ]);
    }

    #[Route('/give', name: 'health_data_give', methods: ['POST'])]
    #[IsCsrfTokenValid(self::TOKEN_ID)]
    public function give(#[CurrentUser] User $user, #[MapQueryParameter] ?string $from = null): RedirectResponse
    {
        $back = $this->backRoute($user, $from);
        $this->consent->give($user);
        $this->addFlash(FlashType::Success->value, 'health_data.flash.given');

        return $this->redirectToRoute($back, status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/refuse', name: 'health_data_refuse', methods: ['POST'])]
    #[IsCsrfTokenValid(self::TOKEN_ID)]
    public function refuse(#[CurrentUser] User $user, #[MapQueryParameter] ?string $from = null): RedirectResponse
    {
        $back = $this->backRoute($user, $from);
        $erased = $this->consent->hasData($user);
        $this->consent->refuse($user);
        $this->addFlash(...$erased
            ? [FlashType::Destructive->value, 'health_data.flash.erased']
            : [FlashType::Info->value, 'health_data.flash.refused']);

        return $this->redirectToRoute($back, status: Response::HTTP_SEE_OTHER);
    }

    /**
     * The first answer goes on to the home page, which asked, unless it is given from the profile; a later one back to the profile.
     */
    private function backRoute(User $user, ?string $from): string
    {
        return 'profile' === $from || $user->getHealthDataConsentAnsweredAt() instanceof \DateTimeImmutable ? 'app_profile' : 'app_home';
    }
}
