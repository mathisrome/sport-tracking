<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\Program;
use App\Entity\User;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ReadsListRows;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * The program list as a Live Component: searched and filtered by status as they change, sorted by a
 * click on a header, archived programs always last.
 */
final class ProgramListTest extends WebTestCase
{
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use ReadsListRows;

    private KernelBrowser $client;
    /** @var array<string, int> program ids by name */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Deleting the user deletes their programs.
        $athlete = self::createUser('athlete@program-list.test', [User::ROLE_ATHLETE]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach (['Bravo' => '2026-03-01', 'Alpha' => '2026-01-01', 'Charlie' => '2026-02-01', 'Archived' => '2026-12-01'] as $name => $start) {
            $program = new Program($athlete, $athlete, $name, new \DateTimeImmutable($start));
            if ('Archived' === $name) {
                $program->archive();
            }
            $em->persist($program);
            $em->flush();
            $this->ids[$name] = (int) $program->getId();
        }
        $this->client->loginUser($athlete);
    }

    public function testSortsByAClickOnAHeaderWithArchivedProgramsLast(): void
    {
        $list = $this->liveList('ProgramList');
        self::assertSame($this->idsOf('Bravo', 'Charlie', 'Alpha', 'Archived'), self::rowIds($list, 'program-row-'), 'Newest start first.');

        $list->call('sort', ['column' => 'name']);
        self::assertSame($this->idsOf('Alpha', 'Bravo', 'Charlie', 'Archived'), self::rowIds($list, 'program-row-'));

        $list->call('sort', ['column' => 'name']);
        self::assertSame($this->idsOf('Charlie', 'Bravo', 'Alpha', 'Archived'), self::rowIds($list, 'program-row-'));
    }

    public function testANarrowListSortsFromItsSortBarAndSumsUpEachRow(): void
    {
        // Under 48rem (CSS only) the header row is hidden: the sort bar sorts with the same action.
        $list = $this->liveList('ProgramList');
        $bar = $list->render()->crawler()->filter('[data-test="program-sort-bar"]');
        self::assertSame('true', $bar->filter('[data-test="sort-bar-start"]')->attr('aria-pressed'));
        self::assertStringContainsString('(descending)', $bar->filter('[data-test="sort-bar-start"]')->text());
        self::assertSame('false', $bar->filter('[data-test="sort-bar-name"]')->attr('aria-pressed'));

        $list->call('sort', ['column' => $bar->filter('[data-test="sort-bar-name"]')->attr('data-live-column-param')]);
        $crawler = $list->render()->crawler();
        self::assertSame($this->idsOf('Alpha', 'Bravo', 'Charlie', 'Archived'), self::rowIds($crawler, 'program-row-'));
        self::assertSame('true', $crawler->filter('[data-test="sort-bar-name"]')->attr('aria-pressed'));

        // The folded columns: status, start date and planned weeks under the name.
        $summary = $crawler->filter(\sprintf('[data-test="program-row-%d"] [data-test="program-summary"]', $this->ids['Alpha']))->text();
        self::assertStringContainsString('Draft', $summary);
        self::assertStringContainsString('Jan 1, 2026', $summary);
    }

    public function testFiltersAsTheSearchAndTheStatusChange(): void
    {
        $list = $this->liveList('ProgramList')->set('q', 'ar');
        self::assertSame($this->idsOf('Charlie', 'Archived'), self::rowIds($list, 'program-row-'));

        $list->set('status', 'archived');
        self::assertSame($this->idsOf('Archived'), self::rowIds($list, 'program-row-'));

        $list->set('q', 'nothing like it');
        self::assertStringContainsString('No program matches these filters.', (string) $list->render());
    }
}
