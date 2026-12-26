<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\SessionFeedbackData;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\FlashType;
use App\Form\SessionFeedbackType;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\WorkoutSessionRecorder;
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
 * A5 · What the athlete felt about a completed session (§7 "Fin de séance", App\Form\SessionFeedbackType):
 * session RPE, corrected duration, note, all optional, validated as they change.
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::FEEDBACK (the session's athlete,
 * for 24 h after its end, A6), checked again by save().
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class SessionFeedbackForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public WorkoutSession $session;

    /**
     * Where the summary was opened from (the history's filters, or the exercise of the progression): kept by the save.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $listQuery = [];

    /**
     * A note was typed on a page left open since before the consent was withdrawn: the save says that it isn't kept.
     */
    #[LiveProp]
    public bool $noteDropped = false;

    public function __construct(
        private readonly WorkoutSessionRecorder $recorder,
    ) {
    }

    #[PostHydrate]
    public function denyUnlessAthlete(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::FEEDBACK, $this->session);
        if (!$this->session->getAthlete()->hasHealthDataConsent()) {
            // A page left open since before the withdrawal still sends its note: the rest is saved without it.
            $this->noteDropped = $this->noteDropped || '' !== trim((string) ($this->formValues['note'] ?? ''));
            unset($this->formValues['note']);
        }
    }

    #[LiveAction]
    public function save(): RedirectResponse
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::FEEDBACK, $this->session);

        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var SessionFeedbackData $data */
        $data = $this->getForm()->getData();
        $this->recorder->saveFeedback($this->session, $data);
        $this->addFlash(FlashType::Info->value, $this->noteDropped ? 'workout.flash.feedback_saved_without_note' : 'workout.flash.feedback_saved');

        return $this->redirectToRoute('app_workout_session_recap', ['id' => $this->session->getId()] + $this->listQuery, Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<SessionFeedbackData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(SessionFeedbackType::class, SessionFeedbackData::fromSession($this->session), [
            'elapsed_minutes' => $this->session->getElapsedMinutes(),
            'with_note' => $this->session->getAthlete()->hasHealthDataConsent(),
        ]);
    }
}
