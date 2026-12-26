<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Dto\SetLogData;
use App\Entity\Program;
use App\Entity\ProgramDay;
use App\Entity\SessionExercise;
use App\Entity\SetDrop;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Enum\Muscle;
use App\Enum\SetTechnique;
use App\Enum\SetType;
use App\Enum\WeightUnit;
use App\Service\HealthDataConsent;
use App\Service\WorkoutSessionRecorder;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A session played without a network (#42): the page a browser keeps, then the sets and notes it sends, the way
 * assets/offline_sets.js does.
 */
final class OfflineSessionTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;

    private KernelBrowser $client;
    private User $coach;
    private User $athlete;
    private int $sessionId;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $this->coach = self::createUser('coach@offline-session.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@offline-session.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($this->coach, $this->athlete);
        $program = new Program($this->athlete, $this->coach, 'Force', new \DateTimeImmutable('monday this week'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $day->addExercise(self::createExercise($this->coach, 'Chest Press', Muscle::Chest, 'Développé machine'));
        $day->addExercise(self::createExercise($this->coach, 'Squat', Muscle::Quadriceps));
        $program->activate();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();
        $this->sessionId = $this->startedAgo($day, '-1 hour');
        $this->client->loginUser($this->athlete);
    }

    public function testThePageHasEveryBlockAndNoHealthData(): void
    {
        $recorder = self::getContainer()->get(WorkoutSessionRecorder::class);
        $recorder->saveNote($this->exercise(0), 'Coude sensible');

        $crawler = $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('Développé machine', $crawler->filter('[data-test="offline-block-1"]')->text());
        self::assertStringContainsString('Squat', $crawler->filter('[data-test="offline-block-2"]')->text());
        self::assertNotNull($crawler->filter('[data-test="offline-block-2"]')->attr('hidden'));
        self::assertStringNotContainsString('Coude sensible', (string) $this->client->getResponse()->getContent());
        // The rows prescribed, then three to add, hidden.
        $prescribed = $this->exercise(0)->getPrescription()->getSets();
        $rows = $crawler->filter('[data-test="offline-block-1"] form[data-type="work"]');
        self::assertCount($prescribed + 3, $rows);
        self::assertCount(3, $crawler->filter('[data-test="offline-block-1"] [data-offline-spare^="work-"][hidden]'));
        self::assertSame('Développé machine, Série 1', $rows->first()->attr('data-label'));
        self::assertNull($rows->first()->attr('data-offline-locked'));

        // Set 1 logged: locked, without "Delete".
        $this->send();
        $crawler = $this->client->request('GET', "/sessions/$this->sessionId/offline");
        $row = $crawler->filter('[data-test="offline-block-1"] form[data-type="work"]')->first();
        self::assertNotNull($row->attr('data-offline-locked'));
        self::assertSame('82,5', $row->filter('[data-test="set-load"]')->attr('value'));
        self::assertCount(0, $crawler->filter('[data-test="set-remove"]'));
    }

    public function testThePageIsForTheAthleteWhilePlaying(): void
    {
        $this->client->loginUser($this->coach);
        $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertResponseRedirects("/sessions/$this->sessionId");
        $this->client->loginUser(self::createUser('stranger@offline-session.test', [User::ROLE_ATHLETE]));
        $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertResponseStatusCodeSame(403);

        $this->finish('now');
        $this->client->loginUser($this->athlete);
        $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertResponseRedirects("/sessions/$this->sessionId");
    }

    public function testASetIsStoredOnceAtTheTimeItWasDone(): void
    {
        $this->send(['secondsAgo' => 1200]);
        self::assertResponseStatusCodeSame(204);
        // The answer was lost: sent again.
        $this->send(['secondsAgo' => 1201]);
        self::assertResponseStatusCodeSame(204);

        $sets = $this->exercise(0)->getSetLogs(SetType::Work);
        self::assertCount(1, $sets);
        self::assertSame([8, '82.5', '8.5'], [$sets[0]->getReps(), $sets[0]->getLoad()?->value, $sets[0]->getRpe()]);
        self::assertEqualsWithDelta(time() - 1200, $sets[0]->getLoggedAt()->getTimestamp(), 5);

        // An older one doesn't undo a correction, a newer one is a correction.
        $this->send(['secondsAgo' => 1500, 'values' => ['reps' => '5', 'load' => '60', 'rpe' => '']]);
        self::assertSame(8, $this->exercise(0)->getSetLogs(SetType::Work)[0]->getReps());
        $this->send(['secondsAgo' => 60, 'unit' => 'lb', 'values' => ['reps' => '9', 'load' => '180', 'rpe' => '']]);
        $sets = $this->exercise(0)->getSetLogs(SetType::Work);
        self::assertCount(1, $sets);
        self::assertSame([9, WeightUnit::Lb], [$sets[0]->getReps(), $sets[0]->getLoad()?->unit]);
    }

    public function testTheSessionResumesOnTheBlockOfTheLastSetAndNoSetIsOlderThanIt(): void
    {
        $this->send(['exercise' => $this->exercise(1)->getId(), 'secondsAgo' => 7200]);
        self::assertResponseStatusCodeSame(204);

        $session = $this->session();
        self::assertSame(2, $session->getCurrentBlock());
        self::assertEquals($session->getStartedAt(), $this->exercise(1)->getSetLogs(SetType::Work)[0]->getLoggedAt());
    }

    public function testASetOfAnEarlierBlockDoesNotMoveTheSessionBack(): void
    {
        $this->send(['exercise' => $this->exercise(1)->getId(), 'secondsAgo' => 60]);
        $this->send(['secondsAgo' => 600]);
        self::assertCount(1, $this->exercise(0)->getSetLogs(SetType::Work));
        self::assertSame(2, $this->session()->getCurrentBlock());

        $this->send(['number' => 2, 'secondsAgo' => 0]);
        self::assertSame(2, $this->session()->getCurrentBlock());
    }

    public function testATimedSetIsStoredWithItsTime(): void
    {
        $this->exercise(0)->getPrescription()->setTimed(true);
        $this->entityManager()->flush();
        $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertSelectorExists('[data-test="offline-block-1"] [data-test="stopwatch-start"]');
        self::assertSelectorNotExists('[data-test="offline-block-2"] [data-test="stopwatch-start"]');

        $this->send(['values' => ['reps' => '100', 'load' => 'PDC', 'rpe' => '', 'minutes' => '4', 'seconds' => '35', 'drops' => []]]);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(275, $this->exercise(0)->getSetLog(SetType::Work, 1)?->getDurationSeconds());

        $this->send(['number' => 2, 'values' => ['reps' => '100', 'load' => 'PDC', 'minutes' => '0', 'seconds' => '0']]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testADropSetIsStoredWithItsDrops(): void
    {
        $this->exercise(0)->getPrescription()->setTechnique(SetTechnique::DropSet);
        $this->entityManager()->flush();
        $crawler = $this->client->request('GET', "/sessions/$this->sessionId/offline");
        $drops = $crawler->filter('[data-test="offline-block-1"] form[data-type="work"]')->first()->filter('[data-offline-drop]');
        self::assertCount(SetLogData::MAX_DROPS, $drops);
        self::assertCount(1, $drops->reduce(static fn (Crawler $drop): bool => null === $drop->attr('hidden')), 'The first one is there to fill.');

        $this->send(['values' => ['reps' => '10', 'load' => '80', 'rpe' => '9', 'drops' => [['reps' => '6', 'load' => '60', 'rpe' => '9,5'], ['reps' => '4', 'load' => 'PDC', 'rpe' => '']]]]);
        self::assertResponseStatusCodeSame(204);
        $stored = $this->exercise(0)->getSetLog(SetType::Work, 1)?->getDrops() ?? [];
        self::assertSame([[6, '60', '9.5'], [4, null, null]], array_map(static fn (SetDrop $drop): array => [$drop->getReps(), $drop->getLoad()?->value, $drop->getRpe()], $stored));
        // Logged: its two drops show, no empty one.
        $crawler = $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertCount(2, $crawler->filter('[data-test="offline-block-1"] form[data-type="work"]')->first()->filter('[data-offline-drop]')->reduce(static fn (Crawler $drop): bool => null === $drop->attr('hidden')));

        $this->send(['number' => 2, 'values' => ['reps' => '10', 'load' => '80', 'drops' => [['reps' => '6', 'load' => '']]]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testTheRequiredRpeIsAskedOnThePageButItsAbsenceLosesNoSet(): void
    {
        $this->user()->setRpeRequired(true);
        $this->entityManager()->flush();
        $crawler = $this->client->request('GET', "/sessions/$this->sessionId/offline");
        self::assertNotNull($crawler->filter('form[data-type="work"] [data-test="set-rpe"]')->attr('required'));
        self::assertNull($crawler->filter('form[data-type="warmup"] [data-test="set-rpe"]')->attr('required'));

        // Typed before the RPE was required, on a page copied then.
        $this->send(['values' => ['reps' => '8', 'load' => '80', 'rpe' => '']]);
        self::assertResponseStatusCodeSame(204);
        self::assertCount(1, $this->exercise(0)->getSetLogs(SetType::Work));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int}>
     */
    public static function refusals(): iterable
    {
        yield 'no such exercise' => [['exercise' => 0], 404];
        yield 'a load that is none' => [['values' => ['reps' => '8', 'load' => '-5', 'rpe' => '']], 422];
        yield 'no reps' => [['values' => ['load' => '80']], 422];
        yield 'an unknown field' => [['values' => ['reps' => '8', 'load' => '80', 'skipped' => '1']], 422];
        yield 'a time on an exercise without one' => [['values' => ['reps' => '8', 'load' => '80', 'seconds' => '30']], 422];
        yield 'drops that are none' => [['values' => ['reps' => '8', 'load' => '80', 'drops' => '1']], 422];
        yield 'a set number out of range' => [['number' => 100], 422];
        yield 'no set 0' => [['number' => 0], 422];
        yield 'done in the future' => [['secondsAgo' => -1], 422];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('refusals')]
    public function testARefusedSetIsNotStored(array $data, int $status): void
    {
        $this->send($data);
        self::assertResponseStatusCodeSame($status);
        self::assertSame([], $this->exercise(0)->getSetLogs(SetType::Work));
    }

    public function testOnlyTheAthleteSendsSetsWithTheirToken(): void
    {
        // Sent to the login page, not refused: the browser keeps the set and tries again.
        $this->send(token: 'forged');
        self::assertResponseRedirects('http://localhost/login');

        $exercise = $this->exercise(0)->getId();
        $this->client->loginUser($this->coach);
        $this->send(['exercise' => $exercise]);
        self::assertResponseStatusCodeSame(403);
        $this->sendNote('Du coach');
        self::assertResponseStatusCodeSame(403);
        $this->client->loginUser(self::createUser('stranger@offline-session.test', [User::ROLE_ATHLETE]));
        $this->send(['exercise' => $exercise]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->exercise(0)->getSetLogs(SetType::Work));
        self::assertNull($this->exercise(0)->getAthleteNote());
    }

    public function testASessionOverIsCorrectedFor24HoursOnly(): void
    {
        $this->finish('-23 hours');
        $this->send();
        self::assertResponseStatusCodeSame(204);
        self::assertTrue($this->session()->isCorrected());

        $this->finish('-25 hours');
        $this->send(['number' => 2]);
        self::assertResponseStatusCodeSame(409);
        $this->sendNote('Trop tard');
        self::assertResponseStatusCodeSame(409);
        self::assertCount(1, $this->exercise(0)->getSetLogs(SetType::Work));
    }

    public function testANoteNeedsTheAthletesConsent(): void
    {
        $this->sendNote('Coude sensible');
        self::assertResponseStatusCodeSame(204);
        self::assertSame('Coude sensible', $this->exercise(0)->getAthleteNote());

        $this->sendNote(str_repeat('a', SessionExercise::NOTE_MAX_LENGTH + 1));
        self::assertResponseStatusCodeSame(422);

        self::getContainer()->get(HealthDataConsent::class)->refuse($this->user());
        $this->sendNote('Coude sensible');
        self::assertResponseStatusCodeSame(409);
        self::assertNull($this->exercise(0)->getAthleteNote());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function send(array $data = [], ?string $token = null): void
    {
        $this->post('sets', $data + [
            'exercise' => $this->exercise(0)->getId(),
            'type' => 'work',
            'number' => 1,
            'secondsAgo' => 30,
            'unit' => 'kg',
            'values' => ['reps' => '8', 'load' => '82,5', 'rpe' => '8,5'],
        ], $token);
    }

    private function sendNote(string $note): void
    {
        $this->post('note', ['exercise' => $this->exercise(0)->getId(), 'note' => $note]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function post(string $path, array $data, ?string $token = null): void
    {
        $settings = $this->client->request('GET', '/')->filter('#offline-sets');
        $this->client->jsonRequest('POST', "/sessions/$this->sessionId/$path", $data, [
            'HTTP_'.strtoupper(str_replace('-', '_', (string) $settings->attr('data-token-header'))) => $token ?? (string) $settings->attr('data-token'),
        ]);
    }

    private function startedAgo(ProgramDay $day, string $when): int
    {
        $session = WorkoutSession::start($day, 1, new \DateTimeImmutable($when));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();

        return (int) $session->getId();
    }

    private function finish(string $when): void
    {
        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE workout_session SET status = ?, finished_at = ?, started_at = ? WHERE id = ?',
            ['completed', new \DateTimeImmutable($when)->format('Y-m-d H:i:s'), new \DateTimeImmutable("$when -1 hour")->format('Y-m-d H:i:s'), $this->sessionId],
        );
    }

    private function session(): WorkoutSession
    {
        $em = $this->entityManager();
        $em->clear();

        return $em->find(WorkoutSession::class, $this->sessionId) ?? self::fail('The session is gone.');
    }

    private function exercise(int $index): SessionExercise
    {
        return $this->session()->getExercises()[$index];
    }

    private function user(): User
    {
        return $this->session()->getAthlete();
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
