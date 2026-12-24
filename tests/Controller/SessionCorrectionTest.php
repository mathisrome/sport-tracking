<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Program;
use App\Entity\SessionExercise;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\ValueObject\Load;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * A6 · A completed session: its athlete corrects it for 24 h after its end, then it is frozen; their coach sees
 * it marked "corrected". It ended on 7 December 2026 at 19:00.
 */
final class SessionCorrectionTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private const string AFTER_23_HOURS = '2026-12-08 18:00';
    private const string AFTER_25_HOURS = '2026-12-08 20:00';

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private WorkoutSession $session;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $this->coach = self::createUser('coach@session-correction.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@session-correction.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);

        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-12-07'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise(self::createExercise($this->coach, 'Chest Press', Muscle::Chest, 'Développé machine'))
            ->getPrescription()->setSets(3)->setReps(6, 8)->setTargetRpe('8,5')->setPercentRm(75);
        $day->addExercise(self::createExercise($this->coach, 'Squat', Muscle::Quadriceps))
            ->getPrescription()->setSets(4)->setReps(5);
        $program->activate();
        $this->session = WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-12-07 18:00'));
        $this->session->getExercises()[0]->logSet(SetType::Work, 1, 8, Load::fromInput('80', WeightUnit::Kg), null, '8', new \DateTimeImmutable('2026-12-07 18:10'));
        $this->session->finish(new \DateTimeImmutable('2026-12-07 19:00'));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->persist($this->session);
        $em->flush();
    }

    public function testASetIsCorrectedTwentyThreeHoursAfterTheEndAndTheCoachSeesIt(): void
    {
        self::mockTime(self::AFTER_23_HOURS);
        $this->client->loginUser($this->athlete);

        // From the summary, which says how long is left.
        $crawler = $this->client->request('GET', $this->recapUrl());
        self::assertSelectorTextContains('[data-test="workout-correction-status"]', 'Il reste 1 h pour corriger cette séance.');
        self::assertSelectorExists('[data-test="session-feedback-form"]');
        self::assertSelectorNotExists('[data-test="session-corrected"]');
        self::assertSelectorTextSame('[data-test="workout-recap-detail"]', 'Corriger mes séries');
        $this->client->click($crawler->filter('[data-test="workout-recap-detail"]')->link());

        // On the session's own page, from its first block, not played full screen again.
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="workout-correction"]', 'Il reste 1 h');
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 1/2');
        self::assertSelectorExists('[data-controller="unsaved-sets"]');
        self::assertSelectorNotExists('[data-focus-mode]');
        self::assertSelectorNotExists('[data-test="wellness-open"]');
        self::assertSelectorExists('[data-test="set-edit"]');

        $row = $this->row(1);
        $row->call('edit');
        $row->submitForm([$this->formName(1) => ['reps' => '8', 'load' => '82,5', 'rpe' => '8']], 'save');
        self::assertResponseIsSuccessful();
        $corrected = $this->reload();
        self::assertSame('82.5', $corrected->getExercises()[0]->getSetLog(SetType::Work, 1)?->getLoad()?->value);
        self::assertEquals(new \DateTimeImmutable(self::AFTER_23_HOURS), $corrected->getCorrectedAt());
        self::assertEquals(new \DateTimeImmutable('2026-12-07 19:00'), $corrected->getFinishedAt());

        $this->client->loginUser($this->coach);
        $this->client->request('GET', $this->recapUrl());
        self::assertSelectorTextSame('[data-test="workout-review"] [data-test="session-corrected"]', 'Corrigée');
        self::assertSelectorTextContains('[data-test="workout-corrected"]', 'le 8 décembre 2026');
        $this->client->request('GET', '/sessions/'.$this->session->getId());
        self::assertSelectorExists('[data-test="session-corrected"]');
        self::assertSelectorNotExists('[data-test="workout-correction"]');
        self::assertSelectorNotExists('[data-test="workout-correction-frozen"]');
        self::assertSelectorNotExists('[data-test="set-edit"]');
        $this->client->request('GET', '/coaching');
        self::assertSelectorTextSame(\sprintf('[data-test="dashboard-session-%d"] [data-test="session-corrected"]', $this->session->getId()), 'Corrigée');
        $this->client->request('GET', \sprintf('/coaching/athletes/%d?tab=sessions', $this->athlete->getId()));
        self::assertSelectorTextSame(\sprintf('[data-test="session-row-%d"] [data-test="session-corrected"]', $this->session->getId()), 'Corrigée');
    }

    public function testNothingIsCorrectedTwentyFiveHoursAfterTheEnd(): void
    {
        // Rendered in time, sent too late: the page left open changes nothing either.
        $set = ['type' => SetType::Work, 'number' => 1];
        foreach ([
            'save' => ['SetLogForm', $set + ['editing' => true]],
            'edit' => ['SetLogForm', $set],
            'remove' => ['SetLogForm', $set + ['editing' => true]],
            'skip' => ['SessionExerciseCard', []],
            'addSet' => ['SessionExerciseCard', []],
            'saveNote' => ['SessionExerciseCard', []],
        ] as $action => [$name, $data]) {
            self::mockTime(self::AFTER_23_HOURS);
            // A logged set is mounted for its viewer: log in again, a request reboots the kernel.
            $this->client->loginUser($this->athlete);
            $component = $this->live($name, ['exercise' => $this->exercise()] + $data);
            $component->render();

            self::mockTime(self::AFTER_25_HOURS);
            self::assertSame(403, $component->call($action)->response()->getStatusCode(), $action);
        }
        self::mockTime(self::AFTER_23_HOURS);
        $feedback = $this->live('SessionFeedbackForm', ['session' => $this->reload()]);
        $feedback->render();
        self::mockTime(self::AFTER_25_HOURS);
        self::assertSame(403, $feedback->call('save')->response()->getStatusCode());

        $frozen = $this->reload();
        self::assertFalse($frozen->isCorrected());
        self::assertFalse($frozen->getExercises()[0]->isSkipped());
        self::assertNull($frozen->getExercises()[0]->getAthleteNote());
        self::assertSame('80', $frozen->getExercises()[0]->getSetLog(SetType::Work, 1)?->getLoad()?->value);

        // Its pages say so, and offer no field.
        $this->client->request('GET', $this->recapUrl());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="workout-correction-status"]', 'Cette séance ne peut plus être corrigée');
        self::assertSelectorTextSame('[data-test="workout-recap-detail"]', 'Voir le détail par bloc');
        self::assertSelectorNotExists('[data-test="session-feedback-form"]');
        self::assertSelectorTextSame('[data-test="workout-recap-feedback-empty"]', "Vous n'avez pas donné votre ressenti.");
        $this->client->request('GET', '/sessions/'.$this->session->getId());
        self::assertSelectorNotExists('[data-test="workout-correction"]');
        self::assertSelectorTextContains('[data-test="workout-correction-frozen"]', 'Cette séance ne peut plus être corrigée');
        self::assertSelectorNotExists('[data-test="set-edit"]');
        self::assertSelectorNotExists('[data-test="set-validate"]');
        self::assertSelectorNotExists('[data-controller~="unsaved-sets"]');
    }

    public function testTheSummaryShowsWhatWasPrescribedAgainstWhatWasDone(): void
    {
        self::mockTime(self::AFTER_25_HOURS);
        $this->client->loginUser($this->athlete);

        $crawler = $this->client->request('GET', $this->recapUrl());

        [$press, $squat] = $this->session->getExercises();
        $row = \sprintf('[data-test="workout-recap-exercise-%d"]', $press->getId());
        self::assertSame(['3 × 6–8', '75 % du max', 'RPE 8,5'], $crawler->filter($row.' [data-test="workout-recap-prescribed"] span')->each(static fn ($part): string => trim($part->text())));
        self::assertSelectorTextSame($row.' [data-test="workout-recap-done"]', '8 × 80 kg (RPE 8)');
        $row = \sprintf('[data-test="workout-recap-exercise-%d"]', $squat->getId());
        self::assertSelectorTextSame($row.' [data-test="workout-recap-prescribed"]', '4 × 5');
        self::assertSelectorTextSame($row.' [data-test="workout-recap-done"]', 'Aucune série enregistrée.');
    }

    public function testTheSummaryOffersToCompleteTheSetsWithoutAnRpe(): void
    {
        self::mockTime(self::AFTER_23_HOURS);
        $this->client->loginUser($this->athlete);
        // Every work set has its RPE: no reminder, a warm-up without one included.
        $at = new \DateTimeImmutable('2026-12-07 18:20');
        [$press, $squat] = $this->session->getExercises();
        $press->logSet(SetType::Warmup, 1, 12, Load::fromInput('40', WeightUnit::Kg), null, null, $at);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        $this->client->request('GET', $this->recapUrl());
        self::assertSelectorExists('[data-test="workout-recap"]');
        self::assertSelectorNotExists('[data-test="workout-recap-missing-rpe"]');

        $squat = $this->reload()->getExercises()[1];
        $squat->logSet(SetType::Work, 1, 5, Load::fromInput('100', WeightUnit::Kg), null, null, $at);
        $squat->logSet(SetType::Work, 2, 5, Load::fromInput('100', WeightUnit::Kg), null, null, $at);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $crawler = $this->client->request('GET', $this->recapUrl());
        self::assertSelectorTextContains('[data-test="workout-recap-missing-rpe"]', '2 séries sans RPE');
        self::assertSelectorExists('meta[name="turbo-cache-control"][content="no-cache"]', 'Going back after filling one in shows the count of now.');
        // Skipped after two sets: nothing is asked about them, completing one would un-skip the exercise.
        $this->reload()->getExercises()[1]->setSkipped(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();
        $this->client->request('GET', $this->recapUrl());
        self::assertSelectorNotExists('[data-test="workout-recap-missing-rpe"]');
        $this->reload()->getExercises()[1]->setSkipped(false);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        // Not completing them is fine: the feedback is still saved from the same page.
        $feedback = $this->live('SessionFeedbackForm', ['session' => $this->reload()]);
        $saved = $feedback->submitForm(['session_feedback' => ['sessionRpe' => '7', 'note' => 'Bonne séance']], 'save')->response();
        self::assertSame([303, $this->recapUrl()], [$saved->getStatusCode(), $saved->headers->get('Location')]);
        self::assertSame([7, 'Bonne séance'], [$this->reload()->getSessionRpe(), $this->reload()->getAthleteNote()]);
        self::assertCount(2, $this->reload()->getExercises()[1]->getSetsWithoutRpe(), 'Still left out.');
        $crawler = $this->client->request('GET', $this->recapUrl());
        self::assertSelectorTextContains('[data-test="workout-recap-missing-rpe"]', '2 séries sans RPE');
        $this->client->click($crawler->filter('[data-test="workout-recap-back"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="workout-recap"]');

        // It opens the block of the first one, the second here, to be corrected.
        $this->client->click($crawler->filter('[data-test="workout-recap-missing-rpe-link"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 2/2');
        self::assertSelectorExists('[data-test="set-edit"]');

        // Frozen: nothing left to complete, no reminder.
        self::mockTime(self::AFTER_25_HOURS);
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', $this->recapUrl());
        self::assertSelectorNotExists('[data-test="workout-recap-missing-rpe"]');
    }

    public function testBrowsingACompletedSessionToCorrectItMovesNoStoredBlockNorEndsItAgain(): void
    {
        self::mockTime(self::AFTER_23_HOURS);
        $this->client->loginUser($this->athlete);

        $player = $this->live('WorkoutPlayer', ['session' => $this->reload()]);
        $player->call('next');

        self::assertSelectorTextContains('[data-test="workout-progress"]', 'Bloc 2/2');
        self::assertSelectorNotExists('[data-test="workout-finish"]');
        self::assertSame(1, $this->reload()->getCurrentBlock());
        self::assertFalse($this->reload()->isCorrected());
    }

    /**
     * The sets of a grouped block, entered round by round, follow the same 24 h.
     */
    public function testAGroupedBlockIsCorrectedForTwentyFourHoursToo(): void
    {
        $program = new Program($this->athlete, $this->coach, 'Superset', new \DateTimeImmutable('2026-12-07'));
        $day = $program->addWeek()->publish()->addDay('Bras');
        $grouped = [];
        foreach (['Curl', 'Dip'] as $name) {
            $grouped[] = $exercise = $day->addExercise(self::createExercise($this->coach, $name, Muscle::Chest));
            $exercise->getPrescription()->setSets(1)->setReps(10);
        }
        $day->groupExercises($grouped, SetTechnique::Superset);
        $this->session = WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-12-07 18:00'));
        $this->session->finish(new \DateTimeImmutable('2026-12-07 19:00'));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->persist($this->session);
        $em->flush();
        self::assertCount(1, $this->session->getBlocks(), 'Both exercises are one block.');
        $position = $this->session->getExercises()[1]->getPosition();

        self::mockTime(self::AFTER_23_HOURS);
        $this->client->loginUser($this->athlete);
        $crawler = $this->client->request('GET', '/sessions/'.$this->session->getId());
        self::assertCount(2, $crawler->filter('[data-test="session-rounds"] [data-test="set-validate"]'));
        $rounds = $this->live('SessionBlockRounds', ['session' => $this->reload()]);
        self::assertSame(200, $rounds->call('addSet', ['position' => $position])->response()->getStatusCode());
        $this->row(1)->submitForm([$this->formName(1) => ['reps' => '10', 'load' => '12', 'rpe' => '8']], 'save');
        self::assertTrue($this->reload()->isCorrected());

        foreach (['addSet' => [], 'removeRow' => ['number' => 2]] as $action => $arguments) {
            self::mockTime(self::AFTER_23_HOURS);
            $rounds = $this->live('SessionBlockRounds', ['session' => $this->reload(), 'workRows' => [$position => 2]]);
            $rounds->render();
            self::mockTime(self::AFTER_25_HOURS);
            self::assertSame(403, $rounds->call($action, ['position' => $position] + $arguments)->response()->getStatusCode(), $action);
        }
    }

    /**
     * Opened from the progression, a correction leads back there: through the blocks, and once the feedback is saved.
     */
    public function testACorrectionOpenedFromTheProgressionLeadsBackToIt(): void
    {
        self::mockTime(self::AFTER_23_HOURS);
        $this->client->loginUser($this->athlete);
        $exercise = $this->session->getExercises()[0]->getExercise()->getId();
        $progress = '/progress?exercise='.$exercise;

        $crawler = $this->client->request('GET', $this->recapUrl().'?exercise='.$exercise);
        self::assertSame($progress, $crawler->filter('[data-test="workout-recap-back"]')->attr('href'));
        $crawler = $this->client->click($crawler->filter('[data-test="workout-recap-detail"]')->link());
        self::assertSame($progress, $crawler->filter('[data-test="workout-back"]')->attr('href'));
        self::assertSame($this->recapUrl().'?exercise='.$exercise, $crawler->filter('[data-test="workout-recap-link"]')->attr('href'));

        $feedback = $this->live('SessionFeedbackForm', ['session' => $this->reload(), 'listQuery' => ['exercise' => (string) $exercise]]);
        self::assertSame($this->recapUrl().'?exercise='.$exercise, $feedback->call('save')->response()->headers->get('Location'));
    }

    public function testTheCoachCorrectsNothing(): void
    {
        self::mockTime(self::AFTER_23_HOURS);
        $this->client->loginUser($this->coach);

        self::assertSame(403, $this->row(1)->call('edit')->response()->getStatusCode());
        self::assertSame(403, $this->row(1)->call('remove')->response()->getStatusCode());
        self::assertFalse($this->reload()->isCorrected());
    }

    private function recapUrl(): string
    {
        return \sprintf('/sessions/%d/recap', $this->session->getId());
    }

    private function row(int $number): TestLiveComponent
    {
        return $this->live('SetLogForm', ['exercise' => $this->exercise(), 'type' => SetType::Work, 'number' => $number]);
    }

    private function formName(int $number): string
    {
        return \sprintf('set_%d_work_%d', $this->session->getExercises()[0]->getId(), $number);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function live(string $name, array $data): TestLiveComponent
    {
        $component = $this->createLiveComponent($name, $data, $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function exercise(): SessionExercise
    {
        return $this->reload()->getExercises()[0];
    }

    /**
     * After a request the kernel has rebooted: read the session again from the current container.
     */
    private function reload(): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();

        return $em->find(WorkoutSession::class, $this->session->getId()) ?? self::fail('The session is gone.');
    }
}
