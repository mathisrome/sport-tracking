<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\UserData;
use App\Entity\User;
use App\Enum\FlashType;
use App\Form\UserType;
use App\Service\UserAdministration;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "New user" form of the admin (§6.4, App\Form\UserType) as a Live Component: fields are validated
 * as they change (template: components/UserForm.html.twig).
 *
 * Its requests go to /_components, not through Admin\UserController: the admin role is checked
 * here again.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ADMIN)]
final class UserForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    public function __construct(
        private readonly UserAdministration $administration,
    ) {
    }

    #[LiveAction]
    public function save(): RedirectResponse
    {
        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var UserData $data */
        $data = $this->getForm()->getData();
        $this->administration->create($data);
        $this->addFlash(FlashType::Success->value, 'admin.users.flash.created');

        return $this->redirectToRoute('app_admin_user_index', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<UserData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(UserType::class, new UserData());
    }
}
