<?php

declare(strict_types=1);

namespace App\Tests\Twig\Components;

use App\Entity\User;
use App\Enum\Muscle;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ReadsListRows;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;

/**
 * C5 · The exercise library table as a Live Component: filtered as the search and the selects change,
 * sorted by a click on a header (a second click flips the order), its state read from the URL.
 */
final class ExerciseListTest extends WebTestCase
{
    use CreatesExercises;
    use CreatesUsers;
    use InteractsWithLiveComponents;
    use ReadsListRows;

    private KernelBrowser $client;
    /** @var array<string, int> exercise ids by name */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $coach = self::createUser('coach@exercise-list.test', [User::ROLE_COACH]);
        foreach (['Exlist Bravo' => Muscle::Back, 'Exlist Alpha' => Muscle::Quadriceps, 'Exlist Charlie' => Muscle::Chest] as $name => $muscle) {
            $this->ids[$name] = (int) self::createExercise($coach, $name, $muscle)->getId();
        }
        $this->client->loginUser($coach);
    }

    public function testFiltersAsTheSearchAndTheMuscleChange(): void
    {
        $list = $this->liveList('ExerciseList')->set('q', 'exlist')->set('scope', 'private');
        self::assertSame($this->idsOf('Exlist Alpha', 'Exlist Bravo', 'Exlist Charlie'), self::rowIds($list, 'exercise-row-'), 'By name, A to Z.');

        $list->set('muscle', 'chest');
        self::assertSame($this->idsOf('Exlist Charlie'), self::rowIds($list, 'exercise-row-'));
    }

    public function testAHeaderSortsAndASecondClickFlipsTheOrder(): void
    {
        $list = $this->liveList('ExerciseList')->set('q', 'exlist')->set('scope', 'private');

        $list->call('sort', ['column' => 'name']);
        self::assertSame($this->idsOf('Exlist Charlie', 'Exlist Bravo', 'Exlist Alpha'), self::rowIds($list, 'exercise-row-'), 'Already by name: Z to A.');
        self::assertSame('descending', $list->render()->crawler()->filter('th:has([data-test="sort-name"])')->attr('aria-sort'));

        $list->call('sort', ['column' => 'muscle']);
        self::assertSame($this->idsOf('Exlist Bravo', 'Exlist Charlie', 'Exlist Alpha'), self::rowIds($list, 'exercise-row-'), 'Back, chest, quadriceps.');
        $crawler = $list->render()->crawler();
        self::assertSame('ascending', $crawler->filter('th:has([data-test="sort-muscle"])')->attr('aria-sort'));
        self::assertSame('none', $crawler->filter('th:has([data-test="sort-name"])')->attr('aria-sort'));
    }

    public function testThePageReadsFiltersAndOrderFromTheUrl(): void
    {
        $crawler = $this->client->request('GET', '/exercises?q=exlist&scope=private&sort=name&direction=desc');
        self::assertResponseIsSuccessful();
        self::assertSame($this->idsOf('Exlist Charlie', 'Exlist Bravo', 'Exlist Alpha'), self::rowIds($crawler, 'exercise-row-'));

        // The pair a form comes back with (ExerciseFilter::toQuery()): another column, then its direction.
        $crawler = $this->client->request('GET', '/exercises?q=exlist&scope=private&sort=muscle&direction=desc');
        self::assertSame($this->idsOf('Exlist Alpha', 'Exlist Charlie', 'Exlist Bravo'), self::rowIds($crawler, 'exercise-row-'), 'Quadriceps, chest, back.');

        // An unknown column or direction falls back to the default order instead of failing.
        $crawler = $this->client->request('GET', '/exercises?q=exlist&scope=private&sort=bogus&direction=sideways');
        self::assertResponseIsSuccessful();
        self::assertSame($this->idsOf('Exlist Alpha', 'Exlist Bravo', 'Exlist Charlie'), self::rowIds($crawler, 'exercise-row-'));
    }

    public function testANarrowListSortsFromItsSortBarAndSumsUpEachRow(): void
    {
        // Under 48rem (CSS only) the header row is hidden: the bar sorts, the summary holds the hidden columns.
        $crawler = $this->liveList('ExerciseList')->set('q', 'Exlist')->render()->crawler();
        self::assertSame(['name', 'muscle', 'scope'], $crawler->filter('[data-test="exercise-sort-bar"] button')->each(static fn ($button) => $button->attr('data-live-column-param')), 'A coach sees the global library and their own.');
        self::assertStringContainsString('Back', $crawler->filter(\sprintf('[data-test="exercise-row-%d"] [data-test="exercise-summary"]', $this->ids['Exlist Bravo']))->text());
    }

    public function testMusclesAreTextNotBadges(): void
    {
        $row = $this->liveList('ExerciseList')->set('q', 'Exlist')->render()->crawler()->filter(\sprintf('[data-test="exercise-row-%d"]', $this->ids['Exlist Bravo']));

        self::assertSame('Back', $row->filter('[data-test="exercise-primary-muscle"]')->text());
        self::assertSame('Back, Private', $row->filter('[data-test="exercise-summary"]')->text());
        self::assertCount(0, $row->filter('[data-slot="badge"]'));
    }

    public function testTheFormsLeadBackToTheFilteredList(): void
    {
        foreach (['/exercises/new', '/exercises/'.$this->ids['Exlist Bravo'].'/edit'] as $url) {
            $back = $this->client->request('GET', $url.'?q=exlist')->filter('[data-test="exercise-back"]');
            self::assertSame('/exercises?q=exlist', $back->attr('href'));
            self::assertSame('Exercise library', trim($back->text()));
        }
    }

    public function testAnAthleteCannotDriveIt(): void
    {
        $this->client->loginUser(self::createUser('athlete@exercise-list.test', [User::ROLE_ATHLETE]));

        self::assertSame(403, $this->liveList('ExerciseList')->response()->getStatusCode());
    }
}
