<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Program;
use App\Entity\User;
use App\Entity\WorkoutSession;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ReadsListRows;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * C2 · An athlete's sessions as a Live Component: the latest first, filtered by status as it changes.
 */
final class WorkoutSessionListTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use ReadsListRows;

    private KernelBrowser $client;
    private User $athlete;
    /** @var array<string, int> session ids by name */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Deleting the users deletes their programs and sessions.
        $coach = self::createUser('coach@workout-session-list.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@workout-session-list.test', [User::ROLE_ATHLETE]);
        self::createActiveLink($coach, $this->athlete);

        $em = self::getContainer()->get(EntityManagerInterface::class);
        $program = new Program($this->athlete, $coach, 'Force', new \DateTimeImmutable('2026-01-05'));
        $day = $program->addWeek()->publish()->addDay('Haut du corps');
        $program->activate();
        $em->persist($program);
        $sessions = [
            'Monday' => WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-01-05 18:00'))->abandon(new \DateTimeImmutable('2026-01-06')),
            'Wednesday' => WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-01-07 18:00')),
            'Tuesday' => WorkoutSession::start($day, 1, new \DateTimeImmutable('2026-01-06 18:00'))->abandon(new \DateTimeImmutable('2026-01-07')),
        ];
        foreach ($sessions as $session) {
            $em->persist($session);
        }
        $em->flush();
        foreach ($sessions as $name => $session) {
            $this->ids[$name] = (int) $session->getId();
        }

        $this->client->loginUser($coach);
    }

    public function testListsTheLatestFirstAndFiltersByStatus(): void
    {
        $list = $this->createLiveComponent('WorkoutSessionList', ['athlete' => $this->athlete], $this->client);
        self::assertSame($this->idsOf('Wednesday', 'Tuesday', 'Monday'), self::rowIds($list, 'session-row-'));

        $list->set('status', 'abandoned');
        self::assertSame($this->idsOf('Tuesday', 'Monday'), self::rowIds($list, 'session-row-'));

        $list->set('status', 'completed');
        self::assertStringContainsString('No session matches this filter.', (string) $list->render());
    }

    public function testANarrowRowSumsUpItsHiddenColumns(): void
    {
        $list = $this->createLiveComponent('WorkoutSessionList', ['athlete' => $this->athlete], $this->client);
        $summary = $list->render()->crawler()->filter(\sprintf('[data-test="session-row-%d"] [data-test="session-summary"]', $this->ids['Monday']))->text();
        self::assertStringContainsString('Abandoned', $summary);
        self::assertStringContainsString('Haut du corps', $summary);
        self::assertStringContainsString('Force', $summary);
    }

    public function testACompletedSessionOpensOnItsRecap(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->find(WorkoutSession::class, $this->ids['Wednesday'])?->finish(new \DateTimeImmutable('2026-01-07 19:00'));
        $em->flush();

        $crawler = $this->createLiveComponent('WorkoutSessionList', ['athlete' => $this->athlete], $this->client)->render()->crawler();
        $open = fn (string $name): string => (string) $crawler->filter(\sprintf('[data-test="session-row-%d"] [data-test="session-open"]', $this->ids[$name]))->attr('href');

        self::assertSame(\sprintf('/sessions/%d/recap', $this->ids['Wednesday']), $open('Wednesday'));
        self::assertSame(\sprintf('/sessions/%d', $this->ids['Monday']), $open('Monday'));
    }
}
