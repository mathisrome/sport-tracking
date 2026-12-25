<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\RegistrationData;
use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Enum\FlashType;
use App\Form\RegistrationType;
use App\Repository\CoachAthleteRepository;
use App\Service\CoachingInvitations;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * Accepting a coach's invitation (§6.1), from the link of the invitation mail. Public: the invitee
 * may have no account yet. They log in (and come back here) or create an account, then accept.
 *
 * A link that is unknown, accepted, cancelled or expired shows the same "invalid invitation" page.
 */
#[Route('/invitation/{token<[0-9a-f]{64}>}', name: 'app_invitation_')]
final class InvitationController extends AbstractController
{
    use TargetPathTrait;

    private const string ACCEPT_TOKEN_ID = 'accept-invitation';
    private const string FIREWALL = 'main';

    public function __construct(
        private readonly CoachAthleteRepository $coachAthleteRepository,
        private readonly CoachingInvitations $invitations,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(string $token): Response
    {
        $link = $this->coachAthleteRepository->findPendingByToken($token);
        if (!$link instanceof CoachAthlete) {
            return $this->invalid();
        }

        return $this->renderShow($link);
    }

    #[Route('/accept', name: 'accept', methods: ['POST'])]
    #[IsGranted(User::ROLE_ATHLETE)]
    #[IsCsrfTokenValid(self::ACCEPT_TOKEN_ID)]
    public function accept(string $token, #[CurrentUser] User $user): Response
    {
        $link = $this->coachAthleteRepository->findPendingByToken($token);
        if (!$link instanceof CoachAthlete) {
            return $this->invalid();
        }

        $refusal = $this->invitations->accept($link, $user);
        if (null !== $refusal) {
            return $this->renderShow($link, $refusal, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->addFlash(FlashType::Success->value, 'invitation.flash.accepted');

        return $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * "I already have an account": the login form brings them back to the invitation.
     */
    #[Route('/login', name: 'login', methods: ['GET'])]
    public function login(Request $request, string $token): Response
    {
        if (!$this->coachAthleteRepository->findPendingByToken($token) instanceof CoachAthlete) {
            return $this->invalid();
        }

        $showUrl = $this->generateUrl('app_invitation_show', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
        if ($this->getUser() instanceof UserInterface) {
            return $this->redirect($showUrl);
        }

        $this->saveTargetPath($request->getSession(), self::FIREWALL, $showUrl);

        return $this->redirectToRoute('app_login');
    }

    #[Route('/register', name: 'register', methods: ['GET', 'POST'])]
    public function register(Request $request, string $token, Security $security): Response
    {
        $link = $this->coachAthleteRepository->findPendingByToken($token);
        if (!$link instanceof CoachAthlete) {
            return $this->invalid();
        }

        if ($this->getUser() instanceof UserInterface) {
            return $this->redirectToRoute('app_invitation_show', ['token' => $token]);
        }

        $data = new RegistrationData();
        $data->email = $link->getInvitedEmail();
        $form = $this->createForm(RegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $this->invitations->register($link, $data);
            // Dispatches LoginSuccessEvent: the session takes the new account's language.
            $security->login($user, 'form_login', self::FIREWALL);
            $this->addFlash(FlashType::Success->value, 'invitation.flash.accepted');

            return $this->redirectToRoute('app_home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('invitation/register.html.twig', [
            'form' => $form,
            'link' => $link,
        ]);
    }

    private function renderShow(CoachAthlete $link, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->render('invitation/show.html.twig', [
            'link' => $link,
            // An admin account manages the platform and trains on nothing (§3).
            'can_accept' => $this->isGranted(User::ROLE_ATHLETE),
            'accept_token_id' => self::ACCEPT_TOKEN_ID,
            'error' => $error,
        ], new Response(status: $status));
    }

    private function invalid(): Response
    {
        return $this->render('invitation/invalid.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }
}
