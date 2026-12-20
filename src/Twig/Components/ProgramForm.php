<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\ProgramData;
use App\Entity\Program;
use App\Entity\User;
use App\Enum\FlashType;
use App\Form\ProgramType;
use App\Security\Voter\AthleteVoter;
use App\Security\Voter\ProgramVoter;
use App\Service\ProgramEditor;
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
 * C3 · General information of a program (App\Form\ProgramType) as a Live Component: creates a program
 * (with its week 1) or edits one (template: components/ProgramForm.html.twig).
 *
 * Its requests go to /_components, not through ProgramController: the rights are checked here again
 * (ProgramVoter::CREATE for the chosen athlete, quota included, or ProgramVoter::EDIT). $program is
 * not writable, so its checksum stops a client from swapping it for another program.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class ProgramForm extends AbstractController
{
    use ComponentWithFormTrait;
    use DefaultActionTrait;

    /** The edited program; null = a new one written by the current user. "program" is the form's name. */
    #[LiveProp(fieldName: 'editedProgram')]
    public ?Program $program = null;

    /**
     * Who a new program is for at first (a coach coming from their athlete's page, C2); ignored unless
     * the user may write for them. The athlete field still lets them change it.
     */
    #[LiveProp]
    public ?User $athlete = null;

    public function __construct(
        private readonly ProgramEditor $editor,
    ) {
    }

    #[LiveAction]
    public function save(): RedirectResponse
    {
        if (!$this->program instanceof Program) {
            $this->denyAccessUnlessGranted(ProgramVoter::CREATE);
        } else {
            $this->denyAccessUnlessGranted(ProgramVoter::EDIT, $this->program);
        }

        // Invalid: throws a 422 and the component re-renders with every error.
        $this->submitForm();

        /** @var ProgramData $data */
        $data = $this->getForm()->getData();

        if ($this->program instanceof Program) {
            $this->editor->update($this->program, $data);
            $this->addFlash(FlashType::Info->value, 'program.flash.updated');

            return $this->redirectToRoute('app_program_edit', ['id' => $this->program->getId()], Response::HTTP_SEE_OTHER);
        }

        $this->denyAccessUnlessGranted(ProgramVoter::CREATE, $data->athlete);
        $program = $this->editor->create($this->viewer(), $data);
        $this->addFlash(FlashType::Success->value, 'program.flash.created');

        return $this->redirectToRoute('app_program_edit', ['id' => $program->getId()], Response::HTTP_SEE_OTHER);
    }

    public function isNew(): bool
    {
        return !$this->program instanceof Program;
    }

    /**
     * Back to where a new program was started from: the athlete's page (C2), else the program list.
     */
    public function getCancelUrl(): string
    {
        if ($this->athlete instanceof User && $this->athlete !== $this->getUser() && $this->isGranted(AthleteVoter::VIEW, $this->athlete)) {
            return $this->generateUrl('app_coaching_athlete_show', ['id' => $this->athlete->getId()]);
        }

        return $this->generateUrl('app_program_index');
    }

    /**
     * @return FormInterface<ProgramData>
     */
    protected function instantiateForm(): FormInterface
    {
        if ($this->program instanceof Program) {
            return $this->createForm(ProgramType::class, ProgramData::fromProgram($this->program));
        }

        $viewer = $this->viewer();
        $data = $this->editor->newData($viewer);
        if ($this->athlete instanceof User && $this->isGranted(ProgramVoter::CREATE, $this->athlete)) {
            $data->athlete = $this->athlete;
        }

        return $this->createForm(ProgramType::class, $data, [
            'athletes' => $this->editor->athleteChoices($viewer),
        ]);
    }

    /**
     * ROLE_ATHLETE is required, so a user is always logged in.
     */
    private function viewer(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw $this->createAccessDeniedException();
    }
}
