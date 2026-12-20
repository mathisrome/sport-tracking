<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\User;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ReadsListRows;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * §6.4 · The admin's user table as a Live Component: filtered as the search and the selects change,
 * sorted by a click on a header.
 */
final class UserListTest extends WebTestCase
{
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use ReadsListRows;

    private const string SEARCH = 'members.user-list.test';

    private KernelBrowser $client;
    /** @var array<string, int> user ids by email's local part */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        foreach (['a' => ['Anna', 'Brown'], 'b' => ['Max', 'Carter'], 'c' => ['Zoe', 'Adams']] as $local => [$first, $last]) {
            $this->ids[$local] = (int) self::createUser($local.'@'.self::SEARCH, [User::ROLE_ATHLETE], firstName: $first, lastName: $last)->getId();
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->find(User::class, $this->ids['b'])?->setActive(false);
        $em->flush();
        $this->client->loginUser(self::createUser('admin@user-list.test', [User::ROLE_ADMIN]));
    }

    public function testFiltersAndSortsByAClickOnAHeader(): void
    {
        $list = $this->liveList('UserList')->set('q', self::SEARCH);
        self::assertSame($this->idsOf('a', 'b', 'c'), self::rowIds($list, 'user-row-'), 'By email by default.');

        $list->call('sort', ['column' => 'name']);
        self::assertSame($this->idsOf('c', 'a', 'b'), self::rowIds($list, 'user-row-'), 'Adams, Brown, Carter.');

        $list->call('sort', ['column' => 'status']);
        self::assertSame($this->idsOf('a', 'c', 'b'), self::rowIds($list, 'user-row-'), 'Active accounts first, then by email.');

        $list->call('sort', ['column' => 'status']);
        self::assertSame($this->idsOf('b', 'a', 'c'), self::rowIds($list, 'user-row-'), 'Flipped: inactive first.');

        $list->set('status', 'active');
        self::assertSame($this->idsOf('a', 'c'), self::rowIds($list, 'user-row-'));
    }

    public function testANarrowListSortsFromItsSortBarAndSumsUpEachRow(): void
    {
        // Under 48rem (CSS only) the header row is hidden: the bar sorts, the summary holds the hidden columns.
        $crawler = $this->liveList('UserList')->set('q', self::SEARCH)->render()->crawler();
        self::assertSame(['name', 'email', 'status'], $crawler->filter('[data-test="user-sort-bar"] button')->each(static fn ($button) => $button->attr('data-live-column-param')));
        $summary = $crawler->filter(\sprintf('[data-test="user-row-%d"] [data-test="user-summary"]', $this->ids['b']))->text();
        self::assertStringContainsString('b@'.self::SEARCH, $summary);
        self::assertStringContainsString('Athlete', $summary);
        self::assertStringContainsString('Deactivated', $summary);
    }

    public function testACoachCannotDriveIt(): void
    {
        $this->client->loginUser(self::createUser('coach@user-list.test', [User::ROLE_COACH]));

        self::assertSame(403, $this->liveList('UserList')->response()->getStatusCode());
    }
}
