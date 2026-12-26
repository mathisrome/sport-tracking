<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SessionCommentData;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\FlashType;
use App\Form\SessionCommentType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\SessionCommenter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\ComponentWithFormTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C4 · The coach's comment on a completed session, at the end of its review (App\Form\SessionCommentType).
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::COMMENT, checked again by save().
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_COACH)]
final class SessionCommentForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public WorkoutSession $session;

    /**
     * The exercise of the progression the review was opened from, if any: kept by the save.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $listQuery = [];

    public function __construct(
        private readonly SessionCommenter $commenter,
    ) {
    }

    #[PostHydrate]
    public function denyUnlessCoach(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::COMMENT, $this->session);
    }

    #[LiveAction]
    public function save(): RedirectResponse
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::COMMENT, $this->session);

        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var SessionCommentData $data */
        $data = $this->getForm()->getData();
        $commented = $this->isCommented();
        $this->commenter->save($this->session, $data->comment);
        $this->addFlash(...match (true) {
            !$commented => [FlashType::Success->value, 'workout.comment.flash.sent'],
            $this->isCommented() => [FlashType::Info->value, 'workout.comment.flash.updated'],
            default => [FlashType::Info->value, 'workout.comment.flash.removed'],
        });

        return $this->redirectToRoute('app_workout_session_recap', ['id' => $this->session->getId()] + $this->listQuery, Response::HTTP_SEE_OTHER);
    }

    public function isCommented(): bool
    {
        return null !== $this->session->getCoachComment();
    }

    /**
     * @return FormInterface<SessionCommentData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(SessionCommentType::class, SessionCommentData::fromSession($this->session), ['commented' => $this->isCommented()]);
    }
}
