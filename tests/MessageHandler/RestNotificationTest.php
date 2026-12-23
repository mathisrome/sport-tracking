<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Dto\SetLogData;
use App\Entity\Program;
use App\Entity\RestTimer;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Locale;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Message\RestTimerElapsed;
use App\Message\RestTimerReminder;
use App\MessageHandler\RestTimerElapsedHandler;
use App\MessageHandler\RestTimerReminderHandler;
use App\Service\RestTimerManager;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\RegistersPushDevices;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * What the athlete reads on their phone around the end of a rest (§5.7, #30): the worker's messages, up to the
 * push service, simulated.
 */
final class RestNotificationTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use CreatesExercises;
    use CreatesUsers;
    use RegistersPushDevices;

    private EntityManagerInterface $em;
    private User $athlete;
    private WorkoutSession $session;
    /** @var list<array{url: string, headers: list<string>, body: string}> */
    private array $requests = [];

    protected function setUp(): void
    {
        self::mockTime('2026-12-02 10:00:00');
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->athlete = self::createUser('athlete@rest-notification.test', [User::ROLE_ATHLETE], Locale::Fr);
        $program = new Program($this->athlete, $this->athlete, 'Program', new \DateTimeImmutable('2026-11-30'));
        $day = $program->addWeek()->publish()->addDay('Push');
        $day->addExercise(self::createExercise($this->athlete, 'Notified press', nameFr: 'Développé prévenu'))->getPrescription()->setSets(2)->setRestSeconds(120);
        $day->addExercise(self::createExercise($this->athlete, 'Notified row'))->getPrescription()->setSets(1)->setRestSeconds(20);
        $this->em->persist($program);
        $this->em->flush();
        $this->session = self::getContainer()->get(WorkoutSessionRecorder::class)->start($day);
        self::registerDevice($this->athlete, 'rest-phone');
        self::mockPushServices($this->requests);
    }

    public function testTheAthleteIsToldTenSecondsBeforeTheEndThenAtTheEnd(): void
    {
        $timer = $this->rest(0, 1);

        self::mockTime('2026-12-02 10:01:49');
        $this->remind($timer);
        self::assertSame([], $this->requests, 'Too early.');

        self::mockTime('2026-12-02 10:01:50');
        $this->remind($timer);
        $path = '/sessions/'.$this->session->getId();
        $tag = 'rest-'.$this->session->getId();
        self::assertSame([['title' => 'Plus que 10 s', 'body' => 'A, Développé prévenu, série 2', 'path' => $path, 'tag' => $tag]], $this->notifications());

        self::mockTime('2026-12-02 10:02:00');
        $this->elapse($timer);
        self::assertSame(['title' => 'Repos terminé, à vous', 'body' => 'A, Développé prévenu, série 2', 'path' => $path, 'tag' => $tag], $this->notifications()[1]);

        // A message handled twice says nothing more.
        $this->elapse($timer);
        self::assertCount(2, $this->requests);
        self::assertContains('TTL: 10', $this->requests[0]['headers']);
        self::assertContains('TTL: 60', $this->requests[1]['headers']);
    }

    public function testInTheLanguageOfTheProfileAndForTheNextExercise(): void
    {
        $this->athlete->setLocale(Locale::En);
        $this->em->flush();
        $this->rest(0, 1);
        $timer = $this->rest(0, 2);

        self::mockTime('2026-12-02 10:02:00');
        $this->elapse($timer);

        self::assertSame(['Rest over, your turn', 'B, Notified row, set 1'], $this->texts());
    }

    public function testARestOfTwentySecondsHasNoReminderAndTheLastSetSaysSo(): void
    {
        $this->log(0, 1);
        $this->log(0, 2);
        $timer = $this->rest(1, 1);
        self::assertSame([RestTimerElapsed::class], $this->sent());

        self::mockTime('2026-12-02 10:00:10');
        $this->remind($timer);
        self::assertSame([], $this->requests);

        self::mockTime('2026-12-02 10:00:20');
        $this->elapse($timer);
        self::assertSame(['Repos terminé, à vous', 'Toutes les séries prévues sont faites.'], $this->texts());
    }

    public function testAShortRestExtendedHasOne(): void
    {
        $timer = $this->rest(1, 1);
        self::getContainer()->get(RestTimerManager::class)->extend($this->session);
        self::assertSame([RestTimerElapsed::class, RestTimerReminder::class, RestTimerElapsed::class], $this->sent());

        self::mockTime('2026-12-02 10:00:25');
        $this->remind($timer);

        self::assertSame('Plus que 10 s', $this->texts()[0]);
    }

    public function testNothingIsSentForARestSkipped(): void
    {
        $timer = $this->rest(0, 1);
        self::getContainer()->get(RestTimerManager::class)->skip($this->session);

        self::mockTime('2026-12-02 10:01:50');
        $this->remind($timer);
        self::mockTime('2026-12-02 10:02:00');
        $this->elapse($timer);

        self::assertSame([], $this->requests);
    }

    public function testAnExtendedRestIsAnnouncedAtItsNewEndOnly(): void
    {
        $timer = $this->rest(0, 1);
        self::getContainer()->get(RestTimerManager::class)->extend($this->session);

        self::mockTime('2026-12-02 10:01:50');
        $this->remind($timer);
        self::mockTime('2026-12-02 10:02:00');
        $this->elapse($timer);
        self::assertSame([], $this->requests);

        self::mockTime('2026-12-02 10:02:05');
        $this->remind($timer);
        self::mockTime('2026-12-02 10:02:15');
        $this->elapse($timer);
        self::assertSame(['Plus que 10 s', 'Repos terminé, à vous'], array_column($this->notifications(), 'title'));
    }

    public function testALateReminderIsLeftOut(): void
    {
        $timer = $this->rest(0, 1);
        self::mockTime('2026-12-02 10:01:56');
        $this->remind($timer);
        self::assertSame([], $this->requests);

        self::mockTime('2026-12-02 10:01:55');
        $this->remind($timer);
        self::assertCount(1, $this->requests);
    }

    public function testADeletedRestIsIgnored(): void
    {
        self::getContainer()->get(RestTimerReminderHandler::class)(new RestTimerReminder(\PHP_INT_MAX));
        self::getContainer()->get(RestTimerElapsedHandler::class)(new RestTimerElapsed(\PHP_INT_MAX));

        self::assertSame([], $this->requests);
    }

    private function rest(int $exercise, int $number): RestTimer
    {
        $this->log($exercise, $number);
        $manager = self::getContainer()->get(RestTimerManager::class);
        $manager->start($this->session);

        return $manager->current($this->session)->running ?? self::fail('No rest is running.');
    }

    private function log(int $exercise, int $number): void
    {
        $data = new SetLogData(SetType::Work);
        $data->reps = 8;
        $data->load = '80';
        $data->rpe = '8';
        self::getContainer()->get(WorkoutSessionRecorder::class)->logSet($this->session->getExercises()[$exercise], SetType::Work, $number, $data, WeightUnit::Kg);
    }

    private function remind(RestTimer $timer): void
    {
        self::getContainer()->get(RestTimerReminderHandler::class)(new RestTimerReminder((int) $timer->getId()));
    }

    private function elapse(RestTimer $timer): void
    {
        self::getContainer()->get(RestTimerElapsedHandler::class)(new RestTimerElapsed((int) $timer->getId()));
    }

    /**
     * @return list<array<string, string>>
     */
    private function notifications(): array
    {
        return array_map(static fn (array $request): array => self::decrypt($request['body']), $this->requests);
    }

    /**
     * @return array{string, string} title and body of the only notification sent
     */
    private function texts(): array
    {
        $notifications = $this->notifications();
        self::assertCount(1, $notifications);

        return [$notifications[0]['title'], $notifications[0]['body']];
    }

    /**
     * @return list<class-string>
     */
    private function sent(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return array_map(static fn (Envelope $envelope): string => $envelope->getMessage()::class, $transport->getSent());
    }
}
