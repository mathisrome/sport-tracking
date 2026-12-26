<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Security\Voter\CoachAthleteVoter;
use App\Service\RpeRequirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\Attribute\PostHydrate;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * C2 · The switch of an athlete's page that makes the RPE mandatory for them, saved as soon as it is changed
 * (template: components/AthleteRpeSetting.html.twig).
 *
 * Its requests go to /_components: the coach's right on the link is checked again on each one.
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_COACH)]
final class AthleteRpeSetting extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public CoachAthlete $link;

    #[LiveProp(writable: true)]
    public bool $required = false;

    /** Shows "Saved" once changed. */
    private bool $saved = false;

    public function __construct(
        private readonly RpeRequirement $rpeRequirement,
    ) {
    }

    public function mount(CoachAthlete $link): void
    {
        $this->link = $link;
        $this->required = $link->isRpeRequired();
    }

    #[PostHydrate]
    public function denyUnlessCoach(): void
    {
        $this->denyAccessUnlessGranted(CoachAthleteVoter::REQUIRE_RPE, $this->link);
    }

    #[LiveAction]
    public function save(): void
    {
        $this->denyAccessUnlessGranted(CoachAthleteVoter::REQUIRE_RPE, $this->link);
        $this->rpeRequirement->saveCoachChoice($this->link, $this->required);
        $this->saved = true;
    }

    public function isSaved(): bool
    {
        return $this->saved;
    }
}
