<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Enum\FlashType;
use App\Enum\Locale;
use App\Form\ProfileType;
use App\Profile\AvatarStorage;
use App\Profile\ProfileData;
use App\Profile\ProfileEditor;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Profile (§6.1), the same screen for every role.
 */
#[IsGranted('ROLE_USER')]
final class ProfileController extends AbstractController
{
    public function __construct(
        private readonly ProfileEditor $profileEditor,
        private readonly AvatarStorage $avatarStorage,
    ) {
    }

    #[Route('/profile', name: 'app_profile', methods: ['GET', 'POST'])]
    public function edit(Request $request, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(ProfileType::class, ProfileData::fromUser($user, Locale::from($request->getLocale())), [
            'has_avatar' => null !== $user->getAvatarPath(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->profileEditor->save($user, $form->getData());
            $this->addFlash(FlashType::Info->value, 'profile.flash.updated');

            return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
        }

        // An invalid form is rendered with a 422 by render().
        return $this->render('profile/edit.html.twig', [
            'form' => $form,
            'avatar_url' => $this->avatarStorage->url($user),
        ]);
    }
}
