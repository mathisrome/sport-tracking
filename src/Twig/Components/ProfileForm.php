<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\ProfileData;
use App\Entity\User;
use App\Enum\FlashType;
use App\Enum\Locale;
use App\Form\ProfileType;
use App\Service\AvatarStorage;
use App\Service\ProfileEditor;
use App\Service\RpeRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Profile form (§6.1, App\Form\ProfileType) as a Live Component: fields are validated as they
 * change (template: components/ProfileForm.html.twig).
 *
 * Its requests go to /_components, not through ProfileController: the logged-in user is checked
 * here again, and the form is always built from that user (no prop to tamper with). The photo is
 * not a model: the browser sends the chosen file with the save action only ("files" modifier).
 */
#[AsLiveComponent]
#[IsGranted('ROLE_USER')]
final class ProfileForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /**
     * Whether the coach requires the RPE, as the page showed it: if they change their mind before "Save", the locked
     * box isn't read as the user's own choice.
     */
    #[LiveProp]
    public bool $rpeRequiredByCoach = false;

    public function __construct(
        private readonly ProfileEditor $profileEditor,
        private readonly AvatarStorage $avatarStorage,
        private readonly LocaleSwitcher $localeSwitcher,
        private readonly RpeRequirement $rpeRequirement,
    ) {
    }

    public function mount(): void
    {
        $this->rpeRequiredByCoach = $this->rpeRequirement->isRequiredByCoach($this->viewer());
    }

    #[LiveAction]
    public function save(Request $request): RedirectResponse
    {
        // The file sent with the action, under the input's name ("profile[avatar]").
        $files = $request->files->all($this->getFormName());
        $this->formValues['avatar'] = $files['avatar'] ?? null;

        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var ProfileData $data */
        $data = $this->getForm()->getData();
        $this->profileEditor->save($this->viewer(), $data);
        $this->addFlash(FlashType::Info->value, 'profile.flash.updated');

        return $this->redirectToRoute('app_profile', status: Response::HTTP_SEE_OTHER);
    }

    public function getAvatarUrl(): ?string
    {
        return $this->avatarStorage->url($this->viewer());
    }

    /**
     * @return FormInterface<ProfileData>
     */
    protected function instantiateForm(): FormInterface
    {
        $user = $this->viewer();

        return $this->createForm(ProfileType::class, ProfileData::fromUser($user, Locale::from($this->localeSwitcher->getLocale())), [
            'has_avatar' => null !== $user->getAvatarPath(),
            'rpe_required_by_coach' => $this->rpeRequiredByCoach,
        ]);
    }

    /**
     * ROLE_USER is required, so a user is always logged in.
     */
    private function viewer(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw $this->createAccessDeniedException();
    }
}
