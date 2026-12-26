<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\NewPasswordData;
use App\Dto\PasswordForgottenData;
use App\Entity\User;
use App\Enum\FlashType;
use App\Form\NewPasswordType;
use App\Form\PasswordForgottenType;
use App\Service\PasswordReset;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RateLimiter\RequestRateLimiterInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;

/**
 * "Forgot your password" (§6.1). Public. The answer to a request is the same whether the email has an account or
 * not; a link that is unknown, expired or already used shows the same "invalid link" page.
 */
#[Route('/reset-password', name: 'app_reset_password_')]
final class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly PasswordReset $passwordReset,
        #[Autowire(service: 'security.login_throttling.main.limiter')]
        private readonly RequestRateLimiterInterface $loginLimiter,
    ) {
    }

    #[Route('', name: 'request', methods: ['GET', 'POST'])]
    public function request(Request $request): Response
    {
        $data = new PasswordForgottenData();
        $form = $this->createForm(PasswordForgottenType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->passwordReset->request((string) $data->email);

            return $this->redirectToRoute('app_reset_password_check_email', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('reset_password/request.html.twig', ['form' => $form]);
    }

    #[Route('/check-email', name: 'check_email', methods: ['GET'])]
    public function checkEmail(): Response
    {
        return $this->render('reset_password/check_email.html.twig', [
            'link_minutes' => PasswordReset::LINK_LIFETIME / 60,
            'throttle_minutes' => PasswordReset::THROTTLE / 60,
        ]);
    }

    /**
     * The link of the mail: the token goes to the session, out of the URL and so of the browser's history.
     */
    #[Route('/{token<[0-9a-zA-Z]{40}>}', name: 'open', methods: ['GET'])]
    public function open(string $token): RedirectResponse
    {
        $this->storeTokenInSession($token);

        return $this->redirectToRoute('app_reset_password_change');
    }

    #[Route('/new', name: 'change', methods: ['GET', 'POST'])]
    public function change(Request $request): Response
    {
        $token = (string) $this->getTokenFromSession();
        $user = $this->passwordReset->findUser($token);
        if (!$user instanceof User) {
            return $this->render('reset_password/invalid.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
        }

        $data = new NewPasswordData();
        $form = $this->createForm(NewPasswordType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->passwordReset->changePassword($token, $user, (string) $data->plainPassword);
            $this->cleanSessionAfterReset();
            // The sign-in form is filled with the account's email, spelled as it expects it.
            $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $user->getEmail());
            // Failed sign-ins before the reset don't make them wait: as after a sign-in, the count starts again.
            $request->attributes->set(SecurityRequestAttributes::LAST_USERNAME, $user->getEmail());
            $this->loginLimiter->reset($request);
            $this->addFlash(FlashType::Success->value, 'reset_password.flash.changed');

            return $this->redirectToRoute('app_login', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('reset_password/change.html.twig', ['form' => $form, 'email' => $user->getEmail()]);
    }
}
