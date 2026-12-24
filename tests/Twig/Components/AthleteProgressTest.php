<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Exercise;
use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\WeightUnit;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\LogsWorkoutSessions;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * A7 · The progression as its athlete and their coach see it (#38): their own page, the tab of the
 * athlete's page, and the Live Component behind both.
 */
final class AthleteProgressTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use LogsWorkoutSessions;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private Exercise $bench;
    private Exercise $squat;
    private WorkoutSession $benchSession;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Deleting the users deletes their programs, sessions and the coach's exercises.
        $this->coach = self::createUser('coach@athlete-progress.test', [User::ROLE_COACH])->setWeightUnit(WeightUnit::Lb);
        $this->athlete = self::createUser('athlete@athlete-progress.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
        $this->bench = self::createExercise($this->coach, 'Bench Press');
        $this->squat = self::createExercise($this->coach, 'Squat');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('2026-01-05'));
        $week = $program->addWeek()->publish();
        $push = $week->addDay('Push');
        $push->addExercise($this->bench)->getPrescription()->setSets(3)->setReps(6, 8);
        $legs = $week->addDay('Legs');
        $legs->addExercise($this->squat)->getPrescription()->setSets(3)->setReps(6, 8);
        $program->activate();
        $em->persist($program);
        $em->flush();
        $this->benchSession = self::logSession($push, '2026-01-05 18:00', [[10, '80'], [8, 'PDC']], warmups: [[10, '40']]);
        self::logSession($legs, '2026-01-07 18:00', [[5, '100']]);
    }

    public function testAnAthleteSeesTheirProgressionInTheirUnit(): void
    {
        $this->client->loginUser($this->athlete);
        $crawler = $this->client->request('GET', '/progress?exercise='.$this->bench->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main h1', 'My progress');
        self::assertSame((string) $this->bench->getId(), $crawler->filter('[data-test="progress-exercise"] option[selected]')->attr('value'));
        self::assertSelectorTextContains('[data-test="progress-readout"]', '80 kg');
        self::assertSelectorTextContains('[data-test="progress-readout"]', '800 kg');
        self::assertCount(1, $crawler->filter('[data-test="progress-session-open"]'));
        self::assertSame('/sessions/'.$this->benchSession->getId().'/recap?exercise='.$this->bench->getId(), $crawler->filter('[data-test="progress-session-open"]')->attr('href'));
        self::assertSame('10 × 80 kg, 8 × PDC', $crawler->filter('[data-test="progress-session-sets"]')->text());
    }

    public function testTheirCoachFindsTheSameViewInTheirOwnUnit(): void
    {
        $this->client->loginUser($this->coach);
        $crawler = $this->client->request('GET', '/coaching/athletes/'.$this->athlete->getId().'?exercise='.$this->bench->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-test="athlete-tab-progress"][aria-selected="true"]');
        $progress = $crawler->filter('[data-test="athlete-progress"]');
        self::assertStringContainsString('176.4 lb', $progress->filter('[data-test="progress-readout"]')->text());
        self::assertStringContainsString('1,764 lb', $progress->filter('[data-test="progress-readout"]')->text());
        self::assertStringContainsString('176.4 lb', $progress->filter('[data-test="progress-session-load"]')->text());
    }

    public function testPickingAnExerciseShowsItsSessions(): void
    {
        $this->client->loginUser($this->athlete);
        $component = $this->createLiveComponent('AthleteProgress', ['athlete' => $this->athlete], $this->client);

        // The last one done first.
        self::assertStringContainsString('5 × 100 kg', (string) $component->render());

        $component->set('exerciseId', (string) $this->bench->getId());
        self::assertStringContainsString('10 × 80 kg', $component->render()->crawler()->filter('[data-test="progress-sessions"]')->text());
        self::assertStringNotContainsString('100 kg', $component->render()->crawler()->filter('[data-test="progress-sessions"]')->text());
    }

    public function testASessionOpenedFromTheProgressionLeadsBackToIt(): void
    {
        $recap = \sprintf('/sessions/%d/recap?exercise=', $this->benchSession->getId());
        $back = function (User $viewer, string $url): string {
            $this->client->loginUser($viewer);
            $crawler = $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();

            return (string) $crawler->filter('[data-test="workout-recap-back"]')->attr('href');
        };

        self::assertSame('/progress?exercise='.$this->bench->getId(), $back($this->athlete, $recap.$this->bench->getId()));
        self::assertSame(\sprintf('/coaching/athletes/%d?tab=progress&exercise=%d', $this->athlete->getId(), $this->bench->getId()), $back($this->coach, $recap.$this->bench->getId()));
        // Typed by hand: the usual way back.
        self::assertSame('/sessions', $back($this->athlete, $recap.'abc'));
    }

    public function testAnExerciseTheAthleteNeverDidFallsBackToTheirLastOne(): void
    {
        $never = self::createExercise($this->coach, 'Never done');
        $this->client->loginUser($this->athlete);

        foreach ([(string) $never->getId(), 'abc', ''] as $typed) {
            $crawler = $this->client->request('GET', '/progress?exercise='.$typed);
            self::assertResponseIsSuccessful();
            self::assertSame((string) $this->squat->getId(), $crawler->filter('[data-test="progress-exercise"] option[selected]')->attr('value'));
            self::assertStringNotContainsString('Never done', $crawler->filter('main')->text());
        }
    }

    public function testAnotherAthleteOrCoachIsRefused(): void
    {
        $strangers = [
            self::createUser('other@athlete-progress.test', [User::ROLE_ATHLETE]),
            self::createUser('other-coach@athlete-progress.test', [User::ROLE_COACH]),
            self::createUser('admin@athlete-progress.test', [User::ROLE_ADMIN]),
        ];
        foreach ($strangers as $stranger) {
            $this->client->loginUser($stranger);
            $component = $this->createLiveComponent('AthleteProgress', ['athlete' => $this->athlete], $this->client);
            $this->client->catchExceptions(true);
            self::assertSame(403, $component->response()->getStatusCode(), (string) $stranger->getEmail());
        }
    }

    public function testAnAthleteWithoutACompletedSessionIsToldSo(): void
    {
        $this->client->loginUser(self::createUser('new@athlete-progress.test', [User::ROLE_ATHLETE]));
        $this->client->request('GET', '/progress');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[data-test="progress-empty"]', 'No set logged in a finished session.');
    }

    public function testTheHomePageLeadsThere(): void
    {
        $this->client->loginUser($this->athlete);
        $crawler = $this->client->request('GET', '/');

        self::assertSame('/progress', $crawler->filter('[data-test="home-progress"]')->attr('href'));
        self::assertSelectorExists('[data-test="tab-bar"] a[href="/progress"], nav a[href="/progress"]');
    }
}
