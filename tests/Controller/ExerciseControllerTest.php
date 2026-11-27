<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\Muscle;
use App\Repository\ExerciseRepository;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesFrenchClient;
use App\Tests\Support\CreatesUsers;
use App\Tests\Support\ExerciseUsageStub;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * C5 · Exercise library through HTTP: filterable table, CRUD of private exercises, read-only
 * global exercises, no deletion of a used exercise.
 */
final class ExerciseControllerTest extends WebTestCase
{
    use CreatesExercises;
    use CreatesFrenchClient;
    use CreatesUsers;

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
        $form = $this->client->getCrawler()->selectButton('Enregistrer')->form([
            'exercise[nameFr]' => 'Tirage poitrine',
            'exercise[nameEn]' => 'Lat Pull Down',
            'exercise[primaryMuscle]' => Muscle::Back->value,
            'exercise[youtubeUrl]' => 'https://youtu.be/UD4U-pvhyo0',
            'exercise[instructionsFr]' => 'Coudes vers les hanches.',
        ]);
        foreach ($form['exercise[secondaryMuscles]'] as $checkbox) {
            if (\in_array(Muscle::Biceps->value, $checkbox->availableOptionValues(), true)) {
                $checkbox->tick();
            }
        }
        $this->client->submit($form);
        self::assertResponseRedirects('/exercises');

        $exercise = $this->findOwnExercise('Lat Pull Down');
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
        $this->client->submitForm('Enregistrer', ['exercise[nameFr]' => 'Tirage vertical']);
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
        self::assertNull($this->findOwnExercise('Lat Pull Down'));
    }

    public function testInvalidSubmissionShowsTheErrors(): void
    {
        $this->client->loginUser($this->coach);
        self::createExercise($this->coach, 'Pull Up', Muscle::Back);

        $this->client->request('GET', '/exercises/new');
        $this->client->submitForm('Enregistrer', [
            'exercise[nameEn]' => 'Pull Up',
            'exercise[youtubeUrl]' => 'https://vimeo.com/123456789',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-slot="field-error"]', 'Un exercice porte déjà ce nom dans cette bibliothèque.');
        self::assertAnySelectorTextContains('[data-slot="field-error"]', "n'est pas un lien de vidéo YouTube");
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

        $this->client->request('POST', \sprintf('/exercises/%d/edit', $global->getId()), ['exercise' => ['nameFr' => 'Piraté']]);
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

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('a[href="/exercises"]');
    }

    public function testACoachHasTheScopeFilter(): void
    {
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/exercises');

        self::assertSelectorExists('[data-test="exercise-filters"] select[name="scope"]');
    }

    public function testSidebarLinksToTheLibrary(): void
    {
        $this->client->loginUser($this->coach);

        $this->client->request('GET', '/exercises');

        self::assertSelectorTextSame('[data-slot="breadcrumb-page"]', "Bibliothèque d'exercices", 'The title is escaped once.');

        self::assertSelectorTextContains('[data-test="sidebar-section-coaching"] [data-active="true"]', "Bibliothèque d'exercices");
        self::assertSelectorNotExists('[data-test="sidebar-section-training"] a[href="/exercises"]');
    }

    private function findOwnExercise(string $nameEn): ?Exercise
    {
        return self::getContainer()->get(ExerciseRepository::class)->findOneBy(['owner' => $this->coach, 'nameEn' => $nameEn]);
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
