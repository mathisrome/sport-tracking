<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\WellnessCurve;
use App\Dto\WellnessHistory;
use App\Entity\User;
use App\Service\ProgressChartFactory;
use App\Service\WellnessHistoryProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\UX\Chartjs\Model\Chart;
use Symfony\UX\TwigComponent\Attribute\AsTwigComponent;

/**
 * C2 · How one of the coach's athletes felt before each session (template: components/AthleteWellness.html.twig),
 * in the "Wellness" tab of their page. Whoever reads it only finds the check-ins of the sessions they may read as
 * the athlete's coach (CoachAthleteRepository::whereSessionFollowedBy()).
 */
#[AsTwigComponent]
final class AthleteWellness
{
    public User $athlete;

    public function __construct(
        private readonly WellnessHistoryProvider $historyProvider,
        private readonly ProgressChartFactory $chartFactory,
        private readonly Security $security,
    ) {
    }

    public function getHistory(): WellnessHistory
    {
        $coach = $this->security->getUser();
        \assert($coach instanceof User);

        return $this->historyProvider->build($this->athlete, $coach);
    }

    public function draw(WellnessCurve $curve): Chart
    {
        return $this->chartFactory->createWellness($curve);
    }
}
