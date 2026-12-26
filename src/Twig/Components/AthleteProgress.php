<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\ExerciseProgress;
use App\Dto\ProgressChart;
use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\Locale;
use App\Security\Voter\AthleteVoter;
use App\Service\ExerciseProgressProvider;
use App\Service\ProgressChartFactory;
use App\Twig\Extension\LoadExtension;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\Chartjs\Model\Chart;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\Metadata\UrlMapping;

/**
 * A7 · An athlete's progression on the exercise they pick (template: components/AthleteProgress.html.twig),
 * on their own page and in the "Progression" tab of their coach (C2). The exercise is in the URL
 * (?exercise=), kept on reload.
 *
 * Its requests go to /_components: $athlete is not writable (its checksum stops a client from swapping it)
 * and access is checked again on each render: the athlete themself, or their active coach,
 * who only finds there the sessions they may read (CoachAthleteRepository::whereSessionFollowedBy()).
 */
#[AsLiveComponent]
#[IsGranted(User::ROLE_ATHLETE)]
final class AthleteProgress extends AbstractController
{
    use DefaultActionTrait;

    #[LiveProp]
    public User $athlete;

    /** Null, or an exercise the athlete never did (typed in the URL): the last one they did. */
    #[LiveProp(writable: true, url: new UrlMapping(as: 'exercise'))]
    public ?string $exerciseId = null;

    /** @var ?list<Exercise> */
    private ?array $done = null;

    public function __construct(
        private readonly ExerciseProgressProvider $progressProvider,
        private readonly ProgressChartFactory $chartFactory,
        private readonly LoadExtension $loadExtension,
        private readonly LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * The exercises to pick from: name by id, in alphabetical order.
     *
     * @return array<int, string>
     */
    public function getExercises(): array
    {
        $locale = Locale::resolve($this->localeSwitcher->getLocale());
        $names = [];
        foreach ($this->done() as $exercise) {
            $names[(int) $exercise->getId()] = $exercise->getDisplayName($locale);
        }
        new \Collator($locale->value)->asort($names);

        return $names;
    }

    public function getExercise(): ?Exercise
    {
        $done = $this->done();

        return array_find($done, fn (Exercise $exercise): bool => (string) $exercise->getId() === $this->exerciseId) ?? $done[0] ?? null;
    }

    public function getProgress(): ?ExerciseProgress
    {
        $exercise = $this->getExercise();

        return $exercise instanceof Exercise ? $this->progressProvider->build($this->athlete, $exercise, $this->viewer(), $this->loadExtension->viewerUnit()) : null;
    }

    public function draw(ProgressChart $chart): Chart
    {
        return $this->chartFactory->create($chart, $this->loadExtension->viewerUnit());
    }

    /** The unit of the volumes and of the axes, the viewer's. */
    public function getUnit(): string
    {
        return $this->loadExtension->viewerUnit()->value;
    }

    /**
     * @return list<Exercise>
     */
    private function done(): array
    {
        if ($this->athlete !== $this->getUser()) {
            $this->denyAccessUnlessGranted(AthleteVoter::VIEW, $this->athlete);
        }

        return $this->done ??= $this->progressProvider->exercises($this->athlete, $this->viewer());
    }

    private function viewer(): User
    {
        $viewer = $this->getUser();
        \assert($viewer instanceof User);

        return $viewer;
    }
}
