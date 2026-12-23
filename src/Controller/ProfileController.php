<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\FlashType;
use App\EventListener\LocaleListener;
use App\Security\Voter\UserVoter;
use App\Service\AccountEraser;
use App\Service\PersonalDataExporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Profile (§6.1), the same screen for every role. The form is the ProfileForm Live Component,
 * which validates and saves through its own requests (/_components). Below it, the user's data
 * (GDPR): download them, or delete the account.
 */
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    public const string DELETE_TOKEN_ID = 'delete-account';

    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    public function edit(#[CurrentUser] User $user): Response
    {
        return $this->render('profile/edit.html.twig', [
            // Has rests to be told about (the settings of this device).
            'can_train' => $this->isGranted(User::ROLE_ATHLETE),
            // The last active admin keeps their account (UserVoter::DELETE_ACCOUNT).
            'can_delete' => $this->isGranted(UserVoter::DELETE_ACCOUNT, $user),
            // What the deletion erases (profile.delete.erased_items.*): a coach also loses their private
            // exercises, and is told that the programs they wrote stay with their athletes.
            'is_coach' => $isCoach = $this->isGranted(User::ROLE_COACH),
            'erased_items' => ['profile', $isCoach ? 'coaching' : 'coach', 'training', ...$isCoach ? ['exercises'] : []],
            'delete_token_id' => self::DELETE_TOKEN_ID,
        ]);
    }

    /**
     * The user's data as a JSON file (PersonalDataExporter).
     */
    #[Route('/profile/export', name: 'app_profile_export', methods: ['GET'])]
    public function export(#[CurrentUser] User $user, PersonalDataExporter $exporter): JsonResponse
    {
        $now = new \DateTimeImmutable();
        $response = JsonResponse::fromJsonString($exporter->export($user, $now));
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(
            HeaderUtils::DISPOSITION_ATTACHMENT,
            \sprintf('sport-tracking-%s.json', $now->format('Y-m-d')),
        ));
        // Personal data: never kept by a cache.
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * Deletes the account (AccountEraser) once the user confirmed with their password, then logs
     * them out: they land on the login page, which they can no longer get past.
     */
    #[Route('/profile/delete', name: 'app_profile_delete', methods: ['POST'])]
    #[IsCsrfTokenValid(self::DELETE_TOKEN_ID)]
    public function delete(
        #[CurrentUser] User $user,
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        AccountEraser $accountEraser,
        Security $security,
    ): RedirectResponse {
        if (!$this->isGranted(UserVoter::DELETE_ACCOUNT, $user)) {
            $this->addFlash(FlashType::Destructive->value, 'profile.delete.flash.last_admin');

            return $this->redirectToRoute('app_profile', [], Response::HTTP_SEE_OTHER);
        }

        if (!$passwordHasher->isPasswordValid($user, $request->getPayload()->getString('password'))) {
            $this->addFlash(FlashType::Destructive->value, 'profile.delete.flash.wrong_password');

            return $this->redirectToRoute('app_profile', [], Response::HTTP_SEE_OTHER);
        }

        $locale = $request->getLocale();
        $accountEraser->erase($user);
        $security->logout(false);

        // The logout empties the session: keep the language for the login page and its message.
        $request->getSession()->set(LocaleListener::SESSION_KEY, $locale);
        $this->addFlash(FlashType::Destructive->value, 'profile.delete.flash.deleted');

        return $this->redirectToRoute('app_login', [], Response::HTTP_SEE_OTHER);
    }
}
