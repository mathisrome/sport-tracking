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
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "New user" form of the admin (§6.4, App\Form\UserType) as a Live Component: fields are validated
 * as they change (template: components/UserForm.html.twig).
 *
 * Its requests go to /_components, not through Admin\UserController: the admin role is checked
 * here again. $listQuery is not writable: its checksum stops a client from changing the way back.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ADMIN)]
final class UserForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /**
     * The filters and order of the list the form was opened from (UserFilter::toQuery(), from the page's
     * query): save and cancel go back to it as it was.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $listQuery = [];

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

        return $this->redirectToRoute('app_admin_user_index', $this->listQuery, Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<UserData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(UserType::class, new UserData());
    }
}
