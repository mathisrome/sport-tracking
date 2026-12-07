<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Enum\FlashType;
use App\Security\Voter\UserVoter;
use App\Service\UserAdministration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * §6.4 · User management: list with role and status, create (UserForm Live Component),
 * deactivate / reactivate. A deactivated account can no longer log in (App\Security\UserChecker).
 */
#[Route('/admin/users', name: 'app_admin_user_')]
#[IsGranted(User::ROLE_ADMIN)]
final class UserController extends AbstractController
{
    /** One token for every status form: the user comes from the route. */
    public const string STATUS_TOKEN_ID = 'user-status';

    public function __construct(
        private readonly UserAdministration $administration,
    ) {
    }

    /** The table is the UserList Live Component, which filters and sorts through its own requests. */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/user/index.html.twig');
    }

    #[Route('/new', name: 'new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->render('admin/user/new.html.twig');
    }

    #[Route('/{id<\d+>}/deactivate', name: 'deactivate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::STATUS_TOKEN_ID)]
    #[IsGranted(UserVoter::SET_STATUS, 'user')]
    public function deactivate(User $user): RedirectResponse
    {
        $this->administration->setActive($user, false);
        $this->addFlash(FlashType::Destructive->value, 'admin.users.flash.deactivated');

        return $this->redirectToRoute('app_admin_user_index', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id<\d+>}/activate', name: 'activate', methods: ['POST'])]
    #[IsCsrfTokenValid(self::STATUS_TOKEN_ID)]
    #[IsGranted(UserVoter::SET_STATUS, 'user')]
    public function activate(User $user): RedirectResponse
    {
        $this->administration->setActive($user, true);
        $this->addFlash(FlashType::Success->value, 'admin.users.flash.activated');

        return $this->redirectToRoute('app_admin_user_index', status: Response::HTTP_SEE_OTHER);
    }
}
