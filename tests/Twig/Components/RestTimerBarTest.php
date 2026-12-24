<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Program;
use App\Entity\RestTimer;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\RestTimerStatus;
use App\Enum\SetType;
use App\Repository\RestTimerRepository;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * A4 · The rest bar of a session (#28), through HTTP the way the browser does: a set validated, the rest
 * started, extended, skipped, the page reloaded.
 */
final class RestTimerBarTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private WorkoutSession $session;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        // One kernel for the test: its clock is the one mocked.
        $this->client->disableReboot();
        self::mockTime(new \DateTimeImmutable('today 10:00'));
        $this->coach = self::createUser('coach@rest-timer-bar.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@rest-timer-bar.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
        $program = new Program($this->athlete, $this->coach, 'Program', new \DateTimeImmutable('monday this week'));
        $day = $program->addWeek()->publish()->addDay('Dos');
        $day->addExercise(self::createExercise($this->coach, 'Bar row'))->getPrescription()->setSets(3)->setRestSeconds(120);
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
        $this->session = self::getContainer()->get(WorkoutSessionRecorder::class)->start($day);
        $this->client->loginUser($this->athlete);
    }

    public function testTheRestIsOfferedStartedExtendedSkippedAndSurvivesAReload(): void
    {
        $this->open();
        self::assertSelectorExists('[data-test="rest-bar"]');
        self::assertSelectorNotExists('[data-test="rest-start"]');

        $this->validateSet(1);
        $this->open();
        self::assertSelectorTextSame('[data-test="rest-start"]', 'Lancer le repos : 2 min');

        $this->bar()->call('start');
        self::assertSelectorTextSame('[data-test="rest-time"]', '2:00');
        self::assertSelectorTextSame('[data-test="rest-announcement"]', 'Repos lancé');
        self::assertSelectorExists('[data-test="rest-extend"][data-focus-after-render]');
        self::assertSelectorNotExists('[data-test="rest-start"]');

        self::mockTime(new \DateTimeImmutable('today 10:00:43'));
        $crawler = $this->open();
        self::assertSelectorTextSame('[data-test="rest-time"]', '1:17');
        self::assertSelectorExists('meta[name="turbo-cache-control"][content="no-preview"]');
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        $timer = $crawler->filter('[data-test="rest-running"]');
        self::assertSame(77000, (int) $timer->attr('data-rest-countdown-ends-at-value') - (int) $timer->attr('data-rest-countdown-now-value'));
        self::assertSame('10000', $timer->attr('data-rest-countdown-remind-before-value'));

        // No reminder for a rest of 20 s.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->createQuery('UPDATE '.RestTimer::class.' t SET t.endsAt = :end WHERE t.session = :session')
            ->execute(['end' => new \DateTimeImmutable('today 10:00:20'), 'session' => $this->session->getId()]);
        self::mockTime(new \DateTimeImmutable('today 10:00:10'));
        self::assertSame('0', $this->open()->filter('[data-test="rest-running"]')->attr('data-rest-countdown-remind-before-value'));
        $em->createQuery('UPDATE '.RestTimer::class.' t SET t.endsAt = :end WHERE t.session = :session')
            ->execute(['end' => new \DateTimeImmutable('today 10:02:00'), 'session' => $this->session->getId()]);
        self::mockTime(new \DateTimeImmutable('today 10:00:43'));

        // A component reads its props from the client's last page: a fresh one after each page load.
        $bar = $this->bar()->call('extend');
        self::assertSelectorTextSame('[data-test="rest-time"]', '1:32');
        self::assertSelectorTextSame('[data-test="rest-announcement"]', '15 s ajoutées, reste 1:32');

        $bar->call('skip');
        self::assertSelectorNotExists('[data-test="rest-running"]');
        self::assertSelectorNotExists('[data-test="rest-start"]');
        self::assertSelectorExists('[role="group"][data-focus-after-render]');
        self::assertSame([RestTimerStatus::Skipped], $this->statuses());
    }

    public function testActionsSentTogetherShowTheLastState(): void
    {
        $this->validateSet(1);
        $this->bar()->call('start');
        $props = $this->client->getCrawler()->filter('[data-live-props-value]')->attr('data-live-props-value');
        $this->client->request('POST', '/_components/RestTimerBar/_batch', ['data' => json_encode([
            'props' => json_decode((string) $props, true, flags: \JSON_THROW_ON_ERROR),
            'actions' => [['name' => 'extend', 'args' => []], ['name' => 'skip', 'args' => []]],
        ], \JSON_THROW_ON_ERROR)]);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test="rest-running"]');
        self::assertSelectorTextSame('[data-test="rest-announcement"]', 'Repos passé');
    }

    public function testAValidatedSetStartsTheRestByItselfAndTellsTheBar(): void
    {
        $this->athlete->setAutoStartRest(true);
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->validateSet(1);
        self::assertSame([RestTimerStatus::Running], $this->statuses());
        self::assertStringContainsString('rest:changed', (string) $this->client->getResponse()->getContent());

        $this->bar()->call('refresh', ['logged' => true]);
        self::assertSelectorTextSame('[data-test="rest-time"]', '2:00');
        self::assertSelectorTextSame('[data-test="rest-announcement"]', 'Repos lancé');
        $this->bar()->call('refresh', ['logged' => false]);
        self::assertSelectorTextSame('[data-test="rest-announcement"]', '');

        self::mockTime(new \DateTimeImmutable('today 10:02'));
        $this->open();
        self::assertSelectorTextSame('[data-test="rest-over"]', 'Repos terminé');
    }

    public function testOnlyTheAthleteOfASessionInProgressHandlesItsRest(): void
    {
        $this->validateSet(1);
        $this->client->loginUser($this->coach);
        $this->open();
        self::assertSelectorNotExists('[data-test="rest-bar"]');
        foreach (['start', 'extend', 'skip'] as $action) {
            self::assertSame(403, $this->bar()->call($action)->response()->getStatusCode());
        }

        $this->client->loginUser(self::createUser('other@rest-timer-bar.test', [User::ROLE_ATHLETE]));
        self::assertSame(403, $this->bar()->response()->getStatusCode());

        self::getContainer()->get(WorkoutSessionRecorder::class)->finish($this->session());
        $this->client->loginUser($this->athlete);
        self::assertSame(403, $this->bar()->call('start')->response()->getStatusCode());
        self::assertSame([], $this->statuses());
    }

    private function open(): Crawler
    {
        $crawler = $this->client->request('GET', '/sessions/'.$this->session->getId());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function validateSet(int $number): void
    {
        $exercise = $this->session()->getExercises()[0];
        $row = $this->createLiveComponent('SetLogForm', ['exercise' => $exercise, 'type' => SetType::Work, 'number' => $number], $this->client);
        $row->submitForm([\sprintf('set_%d_work_%d', $exercise->getId(), $number) => ['reps' => '8', 'load' => '80', 'rpe' => '8']], 'save');
        self::assertResponseIsSuccessful();
    }

    private function bar(): TestLiveComponent
    {
        $component = $this->createLiveComponent('RestTimerBar', ['session' => $this->session()], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function session(): WorkoutSession
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);

        return $em->find(WorkoutSession::class, $this->session->getId()) ?? self::fail('The session is gone.');
    }

    /**
     * @return list<RestTimerStatus>
     */
    private function statuses(): array
    {
        return array_column(self::getContainer()->get(RestTimerRepository::class)->createQueryBuilder('r')
            ->select('r.status')->where('r.session = :session')->setParameter('session', $this->session->getId())
            ->orderBy('r.id')->getQuery()->getResult(), 'status');
    }
}
