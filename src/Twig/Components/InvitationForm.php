<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\InvitationData;
use App\Entity\User;
use App\Enum\FlashType;
use App\Form\InvitationType;
use App\Service\CoachingInvitations;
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
 * C6 · "Invite an athlete" form (App\Form\InvitationType) as a Live Component: the email is checked
 * (§7: valid, not already linked or invited) as soon as it changes (template:
 * components/InvitationForm.html.twig).
 *
 * Its requests go to /_components, not through AthleteController: the coach role is checked here
 * again, and the invitation is always the logged-in coach's (nothing about the coach comes from the
 * client).
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_COACH)]
final class InvitationForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /**
     * The search and order of the list the form was opened from (AthleteFilter::toQuery(), from the page's
     * query): invite and cancel go back to it as it was. Not writable: its checksum stops a client from
     * changing the way back.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $listQuery = [];

    public function __construct(
        private readonly CoachingInvitations $invitations,
    ) {
    }

    #[LiveAction]
    public function invite(): RedirectResponse
    {
        // Invalid: throws a 422 and the component re-renders with the error.
        $this->submitForm();

        /** @var InvitationData $data */
        $data = $this->getForm()->getData();
        $this->invitations->invite($data->coach, (string) $data->email);
        $this->addFlash(FlashType::Success->value, 'coaching.athletes.flash.invited');

        // The page lists the new pending invitation.
        return $this->redirectToRoute('app_coaching_athlete_index', $this->listQuery, Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<InvitationData>
     */
    protected function instantiateForm(): FormInterface
    {
        $coach = $this->getUser();
        if (!$coach instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $this->createForm(InvitationType::class, new InvitationData($coach));
    }
}
