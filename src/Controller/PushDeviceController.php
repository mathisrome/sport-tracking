<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PushDeviceData;
use App\Dto\PushSubscriptionData;
use App\Entity\User;
use App\EventListener\PushDeviceListener;
use App\Service\PushDevices;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Turns the user's notifications on or off on the device in use (§5.7), called by assets/push_device.js.
 */
#[Route('/push-devices', name: 'app_push_device_')]
#[IsGranted('ROLE_USER')]
final class PushDeviceController extends AbstractController
{
    public const string TOKEN_ID = 'push-device';
    public const string TOKEN_HEADER = 'X-CSRF-Token';

    public function __construct(
        private readonly PushDevices $pushDevices,
    ) {
    }

    #[Route('/register', name: 'register', methods: ['POST'])]
    #[IsCsrfTokenValid(self::TOKEN_ID, tokenKey: self::TOKEN_HEADER, tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function register(#[CurrentUser] User $user, #[MapRequestPayload(acceptFormat: 'json')] PushSubscriptionData $data, Request $request): Response
    {
        $device = $this->pushDevices->register($user, $data, $request->headers->get('User-Agent'));
        $request->getSession()->set(PushDeviceListener::SESSION_KEY, $device->getId());

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[Route('/forget', name: 'forget', methods: ['POST'])]
    #[IsCsrfTokenValid(self::TOKEN_ID, tokenKey: self::TOKEN_HEADER, tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function forget(#[CurrentUser] User $user, #[MapRequestPayload(acceptFormat: 'json')] PushDeviceData $data, Request $request): Response
    {
        $this->pushDevices->forgetEndpoint($user, $data->endpoint);
        $request->getSession()->remove(PushDeviceListener::SESSION_KEY);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
