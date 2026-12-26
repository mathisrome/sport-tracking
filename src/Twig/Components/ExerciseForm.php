<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\FlashType;
use App\Form\ExerciseType;
use App\Security\Voter\ExerciseVoter;
use App\Service\ExerciseLibrary;
use App\ValueObject\YouTubeVideo;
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
 * Library exercise form (App\Form\ExerciseType) as a Live Component: fields are validated as they
 * change and the video preview follows the YouTube link (template: components/ExerciseForm.html.twig).
 *
 * Its requests go to /_components, not through ExerciseController: the rights are checked here
 * again (ExerciseVoter::CREATE, i.e. a coach, the admin included, on every request; ExerciseVoter on save).
 * $initialFormData is not writable, so its checksum stops a client from swapping it for another
 * exercise; nor is $listQuery, so the way back to the list can't be changed either.
 */
#[AsLiveComponent]
#[IsGranted(ExerciseVoter::CREATE)]
final class ExerciseForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /** The edited exercise; null = a new one in the current user's library (ExerciseLibrary::newExercise()). */
    #[LiveProp]
    public ?Exercise $initialFormData = null;

    /**
     * The filters and order of the list the form was opened from (ExerciseFilter::toQuery(), from the
     * page's query): save and cancel go back to it as it was.
     *
     * @var array<string, string>
     */
    #[LiveProp]
    public array $listQuery = [];

    public function __construct(
        private readonly ExerciseLibrary $library,
    ) {
    }

    #[LiveAction]
    public function save(): RedirectResponse
    {
        if (!$this->initialFormData instanceof Exercise) {
            $this->denyAccessUnlessGranted(ExerciseVoter::CREATE);
        } else {
            $this->denyAccessUnlessGranted(ExerciseVoter::EDIT, $this->initialFormData);
        }

        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var Exercise $exercise */
        $exercise = $this->getForm()->getData();
        $this->library->save($exercise);

        if (!$this->initialFormData instanceof Exercise) {
            $this->addFlash(FlashType::Success->value, 'exercise.flash.created');
        } else {
            $this->addFlash(FlashType::Info->value, 'exercise.flash.updated');
        }

        return $this->redirectToRoute('app_exercise_index', $this->listQuery, Response::HTTP_SEE_OTHER);
    }

    /**
     * Preview of the link being typed (the form data, not the saved exercise).
     */
    public function getVideo(): ?YouTubeVideo
    {
        /** @var Exercise $exercise */
        $exercise = $this->getForm()->getData();

        return $exercise->getVideo();
    }

    /** An admin edits global and private exercises with the same form: it tells them which one this is. */
    public function isEditedByAdmin(): bool
    {
        return $this->initialFormData instanceof Exercise && $this->isGranted(User::ROLE_ADMIN);
    }

    /**
     * @return FormInterface<Exercise>
     */
    protected function instantiateForm(): FormInterface
    {
        return $this->createForm(ExerciseType::class, $this->initialFormData ?? $this->library->newExercise($this->viewer(), ExerciseScope::tryFrom($this->listQuery['scope'] ?? '')), [
            // Only an admin adds to the global library; an exercise saved stays in its own.
            'choose_library' => !$this->initialFormData instanceof Exercise && $this->isGranted(User::ROLE_ADMIN),
        ]);
    }

    /**
     * ExerciseVoter::CREATE is required, so a user is always logged in.
     */
    private function viewer(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw $this->createAccessDeniedException();
    }
}
