<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\ExerciseScope;
use App\Enum\Muscle;
use App\Repository\ExerciseRepository;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ExerciseUsageStub;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\UX\LiveComponent\Test\InteractsWithLiveComponents;
use Symfony\UX\LiveComponent\Test\TestLiveComponent;

/**
 * C5 · Exercise library through HTTP: filterable table, CRUD of private exercises, read-only
 * global exercises for a coach and full rights on them for the admin (§6.4), no deletion of a used
 * exercise. The create / edit form is the ExerciseForm Live Component: it is submitted through its
 * own requests (/_components), the way the browser does.
 */
final class ExerciseControllerTest extends WebTestCase
{
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;
    use InteractsWithLiveComponents;

    private KernelBrowser $client;
    private User $coach;

    protected function setUp(): void
    {
        $this->client = self::createFrenchClient();
        self::purgeTestExercises();
        $this->coach = self::createUser('coach@exercise-controller.test', [User::ROLE_COACH]);
    }

    public function testCoachCreatesEditsAndDeletesAPrivateExercise(): void
    {
        $this->client->loginUser($this->coach);

        // Create
        $crawler = $this->client->request('GET', '/exercises');
        self::assertResponseIsSuccessful();
        $this->client->click($crawler->filter('[data-test="exercise-new"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller~="live"] form [name="exercise[nameFr]"]');
        $this->exerciseForm()->submitForm(['exercise' => [
            'nameFr' => 'Tirage poitrine',
            'nameEn' => 'Lat Pull Down',
            'primaryMuscle' => Muscle::Back->value,
            'secondaryMuscles' => [Muscle::Biceps->value],
            'youtubeUrl' => 'https://youtu.be/UD4U-pvhyo0',
            'instructionsFr' => 'Coudes vers les hanches.',
        ]], 'save');
        self::assertResponseRedirects('/exercises');

        $exercise = $this->findExercise($this->coach, 'Lat Pull Down');
        self::assertNotNull($exercise);
        self::assertSame($this->coach->getId(), $exercise->getOwner()?->getId(), 'A coach creates private exercises.');
        self::assertSame('Tirage poitrine', $exercise->getNameFr());
        self::assertSame(Muscle::Back, $exercise->getPrimaryMuscle());
        self::assertSame([Muscle::Biceps], $exercise->getSecondaryMuscles());
        self::assertSame('UD4U-pvhyo0', $exercise->getVideo()?->id);

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Exercice créé.');
        $row = \sprintf('[data-test="exercise-row-%d"]', $exercise->getId());
        self::assertSelectorTextContains($row, 'Tirage poitrine');
        self::assertSelectorTextContains($row, 'Privée');
        // A link leaving the app opens the YouTube page: the embed player alone fails (Error 153).
        self::assertSelectorExists($row.' a[href="https://www.youtube.com/watch?v=UD4U-pvhyo0"]');
        self::assertSelectorNotExists($row.' a[href*="youtube-nocookie.com"]');

        // Edit
        $this->client->click($crawler->filter($row.' [data-test="exercise-edit"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('iframe[src="https://www.youtube-nocookie.com/embed/UD4U-pvhyo0"]');
        $this->exerciseForm($exercise)->submitForm(['exercise' => ['nameFr' => 'Tirage vertical']], 'save');
        self::assertResponseRedirects('/exercises');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Exercice modifié.');
        self::assertSelectorTextContains($row, 'Tirage vertical');

        // Delete
        $this->client->submit($crawler->filter($row.' form')->form());
        self::assertResponseRedirects('/exercises');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Exercice supprimé.');
        self::assertSelectorNotExists('[data-test="flash-success"]');
        self::assertSelectorNotExists($row);
        self::assertNull($this->findExercise($this->coach, 'Lat Pull Down'));
    }

    /**
     * docs/DESIGN.md, §3: edit, cancel and delete come back to the list with its filters and order.
     */
    public function testTheFormAndTheDeleteComeBackToTheFilteredList(): void
    {
        $exercise = self::createExercise($this->coach, 'Front Squat', Muscle::Quadriceps);
        $row = \sprintf('[data-test="exercise-row-%d"]', $exercise->getId());
        $query = 'q=front%20squat&muscle=quadriceps&sort=muscle&direction=desc';
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/exercises?'.$query);
        self::assertSame(\sprintf('/exercises/%d/edit?%s', $exercise->getId(), $query), $crawler->filter($row.' [data-test="exercise-edit"]')->attr('href'));
        self::assertSame($query, $crawler->filter('[data-list-query]')->attr('data-list-query'), 'Read by the "New" link (list_query_controller.js).');

        // Edit then cancel: back to the filtered list.
        $crawler = $this->client->click($crawler->filter($row.' [data-test="exercise-edit"]')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('/exercises?'.$query, $crawler->filter('[data-test="exercise-cancel"]')->attr('href'));

        // Edit then save: the form keeps the list's query and goes back to it.
        $this->exerciseForm($exercise, ['q' => 'front squat', 'muscle' => 'quadriceps', 'sort' => 'muscle', 'direction' => 'desc'])
            ->submitForm(['exercise' => ['nameFr' => 'Squat avant']], 'save');
        self::assertResponseRedirects('/exercises?'.$query);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Exercice modifié.');
        self::assertSelectorTextContains($row, 'Squat avant');

        // Delete: back to the filtered list, with the flash.
        $crawler = $this->client->request('GET', '/exercises?'.$query);
        $this->client->submit($crawler->filter($row.' form')->form());
        self::assertResponseRedirects('/exercises?'.$query);
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Exercice supprimé.');
        self::assertNull($this->findExercise($this->coach, 'Front Squat'));
    }

    /**
     * Reached without the list (a direct link), or with other parameters: back to the bare list. Only the
     * known filters travel, defaults left out, never a URL from the request.
     */
    public function testTheFormKeepsOnlyTheKnownFiltersOfTheList(): void
    {
        $exercise = self::createExercise($this->coach, 'Front Squat', Muscle::Quadriceps);
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', \sprintf('/exercises/%d/edit', $exercise->getId()));
        self::assertSame('/exercises', $crawler->filter('[data-test="exercise-cancel"]')->attr('href'));
        $this->exerciseForm($exercise)->submitForm(['exercise' => ['nameFr' => 'Squat avant']], 'save');
        self::assertResponseRedirects('/exercises');

        $crawler = $this->client->request('GET', '/exercises/new?q=+squat+&sort=name&direction=asc&returnTo=https://evil.example&_fragment=x');
        self::assertResponseIsSuccessful();
        self::assertSame('/exercises?q=squat', $crawler->filter('[data-test="exercise-cancel"]')->attr('href'));
    }

    /**
     * A filter typed by hand that the list doesn't know is ignored, as the list itself does: never a 404.
     */
    public function testAnInvalidFilterInTheUrlIsIgnored(): void
    {
        $exercise = self::createExercise($this->coach, 'Front Squat', Muscle::Quadriceps);
        $this->client->loginUser($this->coach);

        $crawler = $this->client->request('GET', '/exercises/new?muscle=bogus&sort=bogus&q[]=x');
        self::assertResponseIsSuccessful();
        self::assertSame('/exercises', $crawler->filter('[data-test="exercise-cancel"]')->attr('href'));

        $crawler = $this->client->request('GET', \sprintf('/exercises/%d/edit?q=squat&muscle=bogus', $exercise->getId()));
        self::assertResponseIsSuccessful();
        self::assertSame('/exercises?q=squat', $crawler->filter('[data-test="exercise-cancel"]')->attr('href'));

        $crawler = $this->client->request('GET', '/exercises');
        $form = $crawler->filter(\sprintf('[data-test="exercise-row-%d"] form', $exercise->getId()))->form();
        $this->client->request('POST', $form->getUri().'?muscle=quadriceps&direction=sideways', $form->getPhpValues());
        self::assertResponseRedirects('/exercises?muscle=quadriceps');
        self::assertNull($this->findExercise($this->coach, 'Front Squat'));
    }

    public function testInvalidSubmissionShowsTheErrors(): void
    {
        $this->client->loginUser($this->coach);
        self::createExercise($this->coach, 'Pull Up', Muscle::Back);

        $this->exerciseForm()->submitForm(['exercise' => [
            'nameEn' => 'Pull Up',
            'youtubeUrl' => 'https://vimeo.com/123456789',
        ]], 'save');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-slot="field-error"]', 'Un exercice porte déjà ce nom dans cette bibliothèque.');
        self::assertAnySelectorTextContains('[data-slot="field-error"]', "n'est pas un lien de vidéo YouTube");
        self::assertNull($this->findExercise($this->coach, 'Pull Up', 2), 'Nothing is saved.');
    }

    public function testAFieldIsValidatedAndTheVideoPreviewedAsItChanges(): void
    {
        $this->client->loginUser($this->coach);
        self::createExercise($this->coach, 'Pull Up', Muscle::Back);
        $form = $this->exerciseForm();

        // As the browser does on a field "change": the new value, and that field marked as validated.
        $form->submitForm(['exercise' => ['nameEn' => 'Pull Up'], 'validatedFields' => ['exercise.nameEn']]);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-slot="field-error"]', 'Un exercice porte déjà ce nom dans cette bibliothèque.');
        self::assertSelectorNotExists('iframe');

        $form->submitForm(['exercise' => ['nameEn' => 'Chin Up', 'youtubeUrl' => 'https://youtu.be/UD4U-pvhyo0']]);
        self::assertSelectorCount(1, 'input[name="exercise[nameEn]"][value="Chin Up"]');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[data-slot="field-error"]');
        self::assertSelectorExists('iframe[src="https://www.youtube-nocookie.com/embed/UD4U-pvhyo0"]');
        self::assertNull($this->findExercise($this->coach, 'Chin Up'), 'A re-render does not save.');
    }

    public function testCoachCannotEditOrDeleteAGlobalExercise(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Bench Press', nameFr: self::GLOBAL_PREFIX.'Développé couché');
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/exercises');
        $row = \sprintf('[data-test="exercise-row-%d"]', $global->getId());
        self::assertSelectorTextContains($row, 'Développé couché');
        self::assertSelectorTextContains($row, 'Globale');
        self::assertSelectorNotExists($row.' [data-test="exercise-edit"]');
        self::assertSelectorNotExists($row.' [data-test="exercise-delete"]');

        $this->client->request('GET', \sprintf('/exercises/%d/edit', $global->getId()));
        self::assertResponseStatusCodeSame(403);

        // Even with props the server would sign, saving is checked against ExerciseVoter.
        $this->exerciseForm($global)->submitForm(['exercise' => ['nameFr' => 'Piraté']], 'save');
        self::assertResponseStatusCodeSame(403);
        self::assertSame(self::GLOBAL_PREFIX.'Développé couché', $this->reload($global)->getNameFr());
    }

    public function testAUsedExerciseCannotBeDeleted(): void
    {
        $exercise = self::createExercise($this->coach, 'Pull Up', Muscle::Back);
        $this->client->loginUser($this->coach);
        $this->client->disableReboot();
        $usage = ExerciseUsageStub::install(self::getContainer());

        // The page is rendered while the exercise is unused, then it gets used before the submission.
        $crawler = $this->client->request('GET', '/exercises');
        $row = \sprintf('[data-test="exercise-row-%d"]', $exercise->getId());
        $deleteForm = $crawler->filter($row.' form')->form();
        $usage->markUsed($exercise);

        $this->client->submit($deleteForm);
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->reload($exercise));

        $this->client->request('GET', '/exercises');
        self::assertSelectorExists($row.' [data-test="exercise-edit"]');
        self::assertSelectorNotExists($row.' [data-test="exercise-delete"]');
        self::assertSelectorTextContains($row.' [data-test="exercise-used"]', 'Utilisé');
    }

    public function testCoachDoesNotSeeAnotherCoachsPrivateExercises(): void
    {
        $other = self::createUser('other-coach@exercise-controller.test', [User::ROLE_COACH]);
        $hidden = self::createExercise($other, 'Secret Row', Muscle::Back);
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/exercises');
        self::assertSelectorNotExists(\sprintf('[data-test="exercise-row-%d"]', $hidden->getId()));

        $this->client->request('GET', \sprintf('/exercises/%d/edit', $hidden->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testTableFilters(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Leg Extension', Muscle::Quadriceps);
        $private = self::createExercise($this->coach, 'Leg Curl Maison', Muscle::Hamstrings);
        $privateQuad = self::createExercise($this->coach, 'Sissy Squat', Muscle::Quadriceps);
        $this->client->loginUser($this->coach);
        $rows = fn (array $query): array => $this->rowIds($this->client->request('GET', '/exercises?'.http_build_query($query))->filter('[data-test^="exercise-row-"]')->extract(['data-test']));

        $byMuscle = $rows(['muscle' => 'quadriceps', 'scope' => '', 'q' => '']);
        self::assertContains($global->getId(), $byMuscle);
        self::assertContains($privateQuad->getId(), $byMuscle);
        self::assertNotContains($private->getId(), $byMuscle);

        self::assertSame([$private->getId(), $privateQuad->getId()], $rows(['scope' => 'private']));

        $global = $rows(['scope' => 'global', 'muscle' => '']);
        self::assertNotContains($private->getId(), $global);
        self::assertNotContains($privateQuad->getId(), $global);

        self::assertSame([$private->getId()], $rows(['q' => 'curl MAISON']));
        self::assertSame([], $rows(['q' => '100%_']), 'LIKE wildcards are escaped.');

        $this->client->request('GET', '/exercises?muscle=unknown');
        self::assertResponseIsSuccessful();
    }

    public function testAthletesHaveNoLibraryPage(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Leg Extension', Muscle::Quadriceps);
        $athlete = self::createUser('athlete@exercise-controller.test', [User::ROLE_ATHLETE]);
        $this->client->loginUser($athlete);

        foreach (['/exercises', '/exercises/new', \sprintf('/exercises/%d/edit', $global->getId())] as $path) {
            $this->client->request('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
        }

        $this->exerciseForm()->response();
        self::assertResponseStatusCodeSame(403, 'The form component itself requires a library to manage.');

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/exercises"]');
    }

    public function testACoachHasTheScopeFilter(): void
    {
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/exercises');

        self::assertSelectorExists('[data-test="exercise-filters"] select[name="scope"]');
    }

    public function testAdminCreatesEditsAndDeletesAGlobalExercise(): void
    {
        $this->client->loginUser($this->admin());

        // Create
        $crawler = $this->client->request('GET', '/exercises');
        self::assertResponseIsSuccessful();
        $this->client->click($crawler->filter('[data-test="exercise-new"]')->link());
        self::assertResponseIsSuccessful();
        $this->exerciseForm()->submitForm(['exercise' => [
            'nameFr' => self::GLOBAL_PREFIX.'Rowing barre',
            'nameEn' => self::GLOBAL_PREFIX.'Barbell Row',
            'primaryMuscle' => Muscle::Back->value,
            'youtubeUrl' => 'https://youtu.be/UD4U-pvhyo0',
            'instructionsFr' => 'Dos plat.',
            'instructionsEn' => 'Flat back.',
        ]], 'save');
        self::assertResponseRedirects('/exercises');

        $exercise = $this->findExercise(null, self::GLOBAL_PREFIX.'Barbell Row');
        self::assertNotNull($exercise);
        self::assertTrue($exercise->isGlobal(), 'The admin creates global exercises.');
        self::assertSame('Flat back.', $exercise->getInstructionsEn());

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-success"]', 'Exercice créé.');
        $row = \sprintf('[data-test="exercise-row-%d"]', $exercise->getId());
        self::assertSelectorTextContains($row, 'Rowing barre');

        // Edit
        $this->client->click($crawler->filter($row.' [data-test="exercise-edit"]')->link());
        self::assertResponseIsSuccessful();
        $this->exerciseForm($exercise)->submitForm(['exercise' => [
            'nameFr' => self::GLOBAL_PREFIX.'Rowing penché',
            'primaryMuscle' => Muscle::Traps->value,
        ]], 'save');
        self::assertResponseRedirects('/exercises');
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-info"]', 'Exercice modifié.');
        self::assertSelectorTextContains($row, 'Rowing penché');
        self::assertTrue($this->reload($exercise)?->isGlobal(), 'Editing keeps the exercise global.');

        // Delete
        $this->client->submit($crawler->filter($row.' form')->form());
        self::assertResponseRedirects('/exercises');
        $this->client->followRedirect();
        self::assertSelectorTextContains('[data-test="flash-destructive"]', 'Exercice supprimé.');
        self::assertNull($this->findExercise(null, self::GLOBAL_PREFIX.'Barbell Row'));
    }

    public function testAGlobalExerciseOfTheAdminIsInEveryCoachsLibrary(): void
    {
        $this->client->loginUser($this->admin());
        $this->exerciseForm()->submitForm(['exercise' => [
            'nameEn' => self::GLOBAL_PREFIX.'Hip Thrust',
            'primaryMuscle' => Muscle::Glutes->value,
        ]], 'save');
        $exercise = $this->findExercise(null, self::GLOBAL_PREFIX.'Hip Thrust');
        self::assertNotNull($exercise);

        $this->client->loginUser($this->coach);
        $this->client->request('GET', '/exercises');
        $row = \sprintf('[data-test="exercise-row-%d"]', $exercise->getId());
        self::assertSelectorTextContains($row, 'Hip Thrust');
        self::assertSelectorTextContains($row, 'Globale');
        self::assertSelectorNotExists($row.' [data-test="exercise-edit"]');
    }

    public function testAdminAddsAPrivateExerciseToTheirOwnLibrary(): void
    {
        $admin = $this->admin();
        $this->client->loginUser($admin);

        $this->exerciseForm()->submitForm(['exercise' => [
            'library' => ExerciseScope::Private->value,
            'nameEn' => 'Admin private curl',
            'primaryMuscle' => Muscle::Biceps->value,
        ]], 'save');

        self::assertResponseRedirects('/exercises');
        self::assertNotNull($this->findExercise($admin, 'Admin private curl'));
        self::assertNull($this->findExercise(null, 'Admin private curl'));
    }

    public function testOnlyAnAdminAddingAnExercisePicksItsLibrary(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Leg Extension', Muscle::Quadriceps);
        $this->client->loginUser($this->admin());
        self::assertCount(1, $this->exerciseForm()->render()->crawler()->filter('[name="exercise[library]"]'));
        self::assertCount(0, $this->exerciseForm($global)->render()->crawler()->filter('[name="exercise[library]"]'));

        $this->client->loginUser($this->coach);
        self::assertCount(0, $this->exerciseForm()->render()->crawler()->filter('[name="exercise[library]"]'));
        $this->exerciseForm()->submitForm(['exercise' => [
            'library' => ExerciseScope::Global->value,
            'nameEn' => self::GLOBAL_PREFIX.'Forged',
            'primaryMuscle' => Muscle::Biceps->value,
        ]], 'save');
        self::assertNull($this->findExercise(null, self::GLOBAL_PREFIX.'Forged'));
    }

    public function testAdminIsToldWhichLibraryTheyChange(): void
    {
        $admin = $this->admin();
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Leg Extension', Muscle::Quadriceps);
        $private = self::createExercise($admin, 'Admin Sissy Squat', Muscle::Quadriceps);
        $this->client->loginUser($admin);

        $this->client->request('GET', '/exercises');
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-row-%d"]', $global->getId()), 'pour tous les coachs et les athlètes');
        self::assertSelectorTextContains(\sprintf('[data-test="exercise-row-%d"]', $private->getId()), 'de votre bibliothèque');

        $this->client->request('GET', \sprintf('/exercises/%d/edit', $global->getId()));
        self::assertSelectorTextContains('[data-test="exercise-library"]', 'Exercice global');
        $this->client->request('GET', \sprintf('/exercises/%d/edit', $private->getId()));
        self::assertSelectorTextContains('[data-test="exercise-library"]', 'bibliothèque privée');
    }

    public function testAdminAddsToTheLibraryTheirListShows(): void
    {
        $this->client->loginUser($this->admin());

        foreach (['' => 'global', '?scope=global' => 'global', '?scope=private' => 'private'] as $query => $library) {
            $crawler = $this->client->request('GET', '/exercises/new'.$query);
            self::assertSame($library, $crawler->filter('[name="exercise[library]"] option[selected]')->attr('value'), $query);
        }
    }

    public function testAdminSeesNoPrivateExerciseOfACoach(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Leg Extension', Muscle::Quadriceps);
        $private = self::createExercise($this->coach, 'Sissy Squat', Muscle::Quadriceps);
        $this->client->loginUser($this->admin());

        $this->client->request('GET', '/exercises');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('[data-test="exercise-row-%d"] [data-test="exercise-edit"]', $global->getId()));
        self::assertSelectorNotExists(\sprintf('[data-test="exercise-row-%d"]', $private->getId()));

        $this->client->request('GET', \sprintf('/exercises/%d/edit', $private->getId()));
        self::assertResponseStatusCodeSame(403, "The admin does not manage a coach's private exercises.");
    }

    public function testAdminCannotDeleteAUsedGlobalExercise(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Leg Extension', Muscle::Quadriceps);
        $this->client->loginUser($this->admin());
        $this->client->disableReboot();
        ExerciseUsageStub::install(self::getContainer())->markUsed($global);

        $this->client->request('GET', '/exercises');

        $row = \sprintf('[data-test="exercise-row-%d"]', $global->getId());
        self::assertSelectorExists($row.' [data-test="exercise-edit"]');
        self::assertSelectorNotExists($row.' [data-test="exercise-delete"]');
        self::assertSelectorTextContains($row.' [data-test="exercise-used"]', 'Utilisé');
    }

    public function testSidebarLinksToTheLibrary(): void
    {
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/exercises');

        self::assertSelectorTextSame('[data-slot="breadcrumb-page"]', "Bibliothèque d'exercices", 'The title is escaped once.');

        self::assertSelectorTextContains('[data-test="sidebar-section-coaching"] [data-active="true"]', "Bibliothèque d'exercices");
        self::assertSelectorNotExists('[data-test="sidebar-section-training"] a[href="/exercises"]');
    }

    /**
     * The ExerciseForm Live Component, requested through $this->client (its locale and user). Errors
     * are rendered as for a browser (422, 403) instead of being thrown.
     */
    /**
     * @param array<string, string> $listQuery
     */
    private function exerciseForm(?Exercise $exercise = null, array $listQuery = []): TestLiveComponent
    {
        $component = $this->createLiveComponent('ExerciseForm', ['initialFormData' => $exercise, 'listQuery' => $listQuery], $this->client);
        $this->client->catchExceptions(true);

        return $component;
    }

    private function admin(): User
    {
        return self::createUser('admin@exercise-controller.test', [User::ROLE_ADMIN]);
    }

    /**
     * The $expected-th exercise named $nameEn in the library of $owner (null = global).
     */
    private function findExercise(?User $owner, string $nameEn, int $expected = 1): ?Exercise
    {
        $found = self::getContainer()->get(ExerciseRepository::class)->findBy(['owner' => $owner, 'nameEn' => $nameEn]);

        return \count($found) >= $expected ? $found[$expected - 1] : null;
    }

    private function reload(Exercise $exercise): ?Exercise
    {
        return self::getContainer()->get(ExerciseRepository::class)->find($exercise->getId());
    }

    /**
     * @param list<string> $dataTests "exercise-row-{id}" values
     *
     * @return list<int>
     */
    private function rowIds(array $dataTests): array
    {
        return array_map(static fn (string $value): int => (int) substr($value, \strlen('exercise-row-')), $dataTests);
    }
}
