<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\CoachAthlete;
use App\Entity\User;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ReadsListRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * C6 · The coach's athletes as a Live Component: searched as the text changes, sorted by a click on
 * a header.
 */
final class AthleteListTest extends WebTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use ReadsListRows;

    private KernelBrowser $client;
    /** @var array<string, int> link ids by athlete's last name */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $coach = self::createUser('coach@athlete-list.test', [User::ROLE_COACH]);
        foreach (['Brown' => ['z', '2026-01-01'], 'Adams' => ['y', '2026-03-01'], 'Carter' => ['x', '2026-02-01']] as $last => [$local, $since]) {
            $athlete = self::createUser($local.'@athlete-list.test', [User::ROLE_ATHLETE], firstName: 'Sam', lastName: $last);
            $link = new CoachAthlete($coach, (string) $athlete->getEmail())->accept($athlete, new \DateTimeImmutable($since));
            $this->ids[$last] = (int) self::persistLink($link)->getId();
        }
        $this->client->loginUser($coach);
    }

    public function testSearchesAndSortsByAClickOnAHeader(): void
    {
        $list = $this->liveList('AthleteList');
        self::assertSame($this->idsOf('Adams', 'Brown', 'Carter'), self::rowIds($list, 'athlete-row-'), 'By name by default.');

        $list->call('sort', ['column' => 'since']);
        self::assertSame($this->idsOf('Adams', 'Carter', 'Brown'), self::rowIds($list, 'athlete-row-'), 'Latest first on a first click.');

        $list->call('sort', ['column' => 'email']);
        self::assertSame($this->idsOf('Carter', 'Adams', 'Brown'), self::rowIds($list, 'athlete-row-'), 'x@, y@, z@.');

        $list->set('q', 'BRO');
        self::assertSame($this->idsOf('Brown'), self::rowIds($list, 'athlete-row-'));

        $list->set('q', 'nobody');
        self::assertStringContainsString('No athlete matches this search.', (string) $list->render());
    }

    public function testANarrowListSortsFromItsSortBarAndSumsUpEachRow(): void
    {
        // Under 48rem (CSS only) the header row is hidden: the bar sorts, the summary holds the hidden columns.
        $crawler = $this->liveList('AthleteList')->render()->crawler();
        self::assertSame(['name', 'email', 'since'], $crawler->filter('[data-test="athlete-sort-bar"] button')->each(static fn ($button) => $button->attr('data-live-column-param')));
        $summary = $crawler->filter(\sprintf('[data-test="athlete-row-%d"] [data-test="athlete-summary"]', $this->ids['Adams']))->text();
        self::assertStringContainsString('y@athlete-list.test', $summary);
        self::assertStringContainsString('Coached since Mar 1, 2026', $summary);
    }

    public function testAnAthleteCannotDriveIt(): void
    {
        $this->client->loginUser(self::createUser('athlete@athlete-list.test', [User::ROLE_ATHLETE]));

        self::assertSame(403, $this->liveList('AthleteList')->response()->getStatusCode());
    }
}
