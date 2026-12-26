<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\WellnessCheckInData;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\FlashType;
use App\Form\WellnessCheckInType;
use App\Repository\WellnessCheckInRepository;
use App\Security\Voter\WorkoutSessionVoter;
use App\Service\WellnessCheckInRecorder;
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
 * A3 · How the athlete feels before a session (App\Form\WellnessCheckInType), then on to the session.
 *
 * Its requests go to /_components: each one needs WorkoutSessionVoter::PLAY (the session's athlete, while
 * it is in progress), checked again by save(), and the athlete's consent (HealthDataConsent).
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class WellnessCheckInForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    #[LiveProp]
    public WorkoutSession $session;

    public function __construct(
        private readonly WellnessCheckInRecorder $recorder,
        private readonly WellnessCheckInRepository $wellnessCheckInRepository,
    ) {
    }

    #[PostHydrate]
    public function denyUnlessAthlete(): void
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::PLAY, $this->session);
        if (!$this->session->getAthlete()->hasHealthDataConsent()) {
            throw $this->createAccessDeniedException('The athlete has not consented to their health data being kept.');
        }
    }

    #[LiveAction]
    public function save(): RedirectResponse
    {
        $this->denyAccessUnlessGranted(WorkoutSessionVoter::PLAY, $this->session);

        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var WellnessCheckInData $data */
        $data = $this->getForm()->getData();
        $wasGiven = $this->isGiven();
        if ($this->recorder->save($this->session, $data)) {
            $this->addFlash(FlashType::Info->value, 'wellness.flash.saved');
        } elseif ($wasGiven) {
            $this->addFlash(FlashType::Info->value, 'wellness.flash.removed');
        }

        return $this->redirectToRoute('app_workout_session_show', ['id' => $this->session->getId()], Response::HTTP_SEE_OTHER);
    }

    /**
     * Given already: this corrects it, there is nothing to skip any more.
     */
    public function isGiven(): bool
    {
        return $this->recorder->isGiven($this->session);
    }

    /**
     * @return FormInterface<WellnessCheckInData>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(WellnessCheckInType::class, WellnessCheckInData::fromCheckIn($this->wellnessCheckInRepository->findForSession($this->session)));
    }

    /**
     * No request while the sliders move: nothing to validate there, and a gym's network is slow. The
     * values go with the save.
     */
    private function getDataModelValue(): string
    {
        return 'norender|*';
    }
}
