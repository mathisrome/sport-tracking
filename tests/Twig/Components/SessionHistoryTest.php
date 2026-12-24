<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ReadsListRows;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * A6 · The athlete's history: their own sessions by week, the latest first, filtered by status and program.
 */
final class SessionHistoryTest extends WebTestCase
{
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use ReadsListRows;

    private KernelBrowser $client;
    private Program $strength;
    /** @var array<string, int> session ids by name */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        $athlete = self::createUser('athlete@session-history.test', [User::ROLE_ATHLETE]);
        $other = self::createUser('other@session-history.test', [User::ROLE_ATHLETE]);
        $this->strength = $this->program($athlete, 'Force', '2026-01-05');
        $cardio = $this->program($athlete, 'Cardio', '2026-02-02');
        $this->program($athlete, 'Jamais joué', '2026-03-02');
        $theirs = $this->program($other, 'Autre', '2026-01-05');

        $this->session('Sunday', $this->strength, '2026-01-11 23:30')->finish(new \DateTimeImmutable('2026-01-11 23:50'));
        $this->session('Monday', $this->strength, '2026-01-12 00:10')->abandon(new \DateTimeImmutable('2026-01-13 10:00'));
        $this->session('Tuesday', $cardio, '2026-01-13 18:00')->finish(new \DateTimeImmutable('2026-01-13 19:00'));
        $this->session('Theirs', $theirs, '2026-01-13 18:00')->finish(new \DateTimeImmutable('2026-01-13 19:00'));
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        $this->client->loginUser($athlete);
    }

    public function testTheAthleteSeesTheirOwnSessionsByWeekTheLatestFirst(): void
    {
        $crawler = $this->client->request('GET', '/sessions');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('main h1', 'Mes séances');
        self::assertSame(['Semaine du 12 janvier 2026', 'Semaine du 5 janvier 2026'], $crawler->filter('[data-test="history-week-title"]')->each(static fn (Crawler $title): string => trim($title->text())));
        self::assertSame($this->idsOf('Tuesday', 'Monday'), self::rowIds($crawler->filter('[data-test="history-week-2026-01-12"]'), 'history-row-'));
        self::assertSame($this->idsOf('Sunday'), self::rowIds($crawler->filter('[data-test="history-week-2026-01-05"]'), 'history-row-'));
        // Only the programs played are offered, the latest started first.
        self::assertSame(['Tous les programmes', 'Cardio', 'Force'], $crawler->filter('select[name="program"] option')->each(static fn (Crawler $option): string => trim($option->text())));
        // On a phone, the columns fold under the day.
        $summary = $crawler->filter(\sprintf('[data-test="history-row-%d"] [data-test="history-summary"]', $this->ids['Monday']))->text();
        self::assertStringContainsString('Abandonnée', $summary);
        self::assertStringContainsString('Force', $summary);
        self::assertStringContainsString('Semaine 1', $summary);
    }

    public function testFiltersByStatusAndProgram(): void
    {
        $history = $this->liveList('SessionHistory');

        $history->set('status', 'completed');
        self::assertSame($this->idsOf('Tuesday', 'Sunday'), self::rowIds($history, 'history-row-'));
        $history->set('program', $this->strength->getId());
        self::assertSame($this->idsOf('Sunday'), self::rowIds($history, 'history-row-'));
        $history->set('status', '');
        self::assertSame($this->idsOf('Monday', 'Sunday'), self::rowIds($history, 'history-row-'));

        $history->set('status', 'in_progress');
        $empty = $history->render()->crawler()->filter('[data-test="history-empty"]');
        self::assertStringContainsString('Aucune séance ne correspond à ces filtres.', $empty->text());
        self::assertSame('/sessions', $empty->filter('[data-test="history-clear"]')->attr('href'));
    }

    public function testTheProgramOfSomeoneElseShowsNothing(): void
    {
        $theirs = self::getContainer()->get(EntityManagerInterface::class)->find(WorkoutSession::class, $this->ids['Theirs'])?->getProgram()->getId();

        $this->client->request('GET', '/sessions?program='.$theirs);

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-test^="history-row-"]');
        self::assertSelectorExists('[data-test="history-empty"]');
    }

    public function testAFilterTypedByHandIsDropped(): void
    {
        $crawler = $this->client->request('GET', '/sessions?status=nope&program=nope');

        self::assertResponseIsSuccessful();
        self::assertSame($this->idsOf('Tuesday', 'Monday', 'Sunday'), self::rowIds($crawler, 'history-row-'));
    }

    public function testASessionOpenedFromTheFilteredListLeadsBackToIt(): void
    {
        $list = \sprintf('/sessions?status=completed&program=%d', $this->strength->getId());
        $crawler = $this->client->request('GET', $list);
        $link = $crawler->filter(\sprintf('[data-test="history-row-%d"] [data-test="history-open"]', $this->ids['Sunday']));
        self::assertSame(\sprintf('/sessions/%d/recap?status=completed&program=%d', $this->ids['Sunday'], $this->strength->getId()), $link->attr('href'));

        // The summary, then its blocks, then the summary again: each keeps the way back.
        $crawler = $this->client->click($link->link());
        self::assertSelectorTextSame('[data-test="workout-recap-back"]', 'Mes séances');
        self::assertSame($list, $crawler->filter('[data-test="workout-recap-back"]')->attr('href'));
        $crawler = $this->client->click($crawler->filter('[data-test="workout-recap-detail"]')->link());
        self::assertSame($list, $crawler->filter('[data-test="workout-back"]')->attr('href'));
        $crawler = $this->client->click($crawler->filter('[data-test="workout-recap-link"]')->link());
        self::assertSame($list, $crawler->filter('[data-test="workout-recap-back"]')->attr('href'));
    }

    public function testASessionNotCompletedOpensOnItsBlocks(): void
    {
        $crawler = $this->client->request('GET', '/sessions');

        self::assertSame('/sessions/'.$this->ids['Monday'], $crawler->filter(\sprintf('[data-test="history-row-%d"] [data-test="history-open"]', $this->ids['Monday']))->attr('href'));
    }

    public function testWithoutAnySessionItSaysSo(): void
    {
        $this->client->loginUser(self::createUser('new@session-history.test', [User::ROLE_ATHLETE]));

        $this->client->request('GET', '/sessions');

        self::assertSelectorTextContains('[data-test="history-empty"]', 'Aucune séance pour le moment.');
        self::assertSelectorNotExists('[data-test="history-clear"]');
    }

    public function testTheAdminHasNoHistory(): void
    {
        $this->client->loginUser(self::createUser('admin@session-history.test', [User::ROLE_ADMIN]));

        $this->client->request('GET', '/sessions');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(403, $this->liveList('SessionHistory')->response()->getStatusCode());
    }

    private function program(User $athlete, string $name, string $startDate): Program
    {
        $program = new Program($athlete, $athlete, $name, new \DateTimeImmutable($startDate));
        $program->addWeek()->publish()->addDay('Haut du corps');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($program);
        $em->flush();

        return $program;
    }

    private function session(string $name, Program $program, string $startedAt): WorkoutSession
    {
        $day = $program->getWeeks()->first() ?: self::fail('The program has a week.');
        $session = WorkoutSession::start($day->getOrderedDays()[0], 1, new \DateTimeImmutable($startedAt));
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($session);
        $em->flush();
        $this->ids[$name] = (int) $session->getId();

        return $session;
    }
}
