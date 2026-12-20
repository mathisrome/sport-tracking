<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Exercise;
use App\Entity\User;
use App\Enum\Locale;
use App\Enum\Muscle;
use App\Tests\Support\CreatesExercises;
use App\Tests\Support\CreatesUsers;
use App\Validator\YouTubeUrl;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Library exercise rules (§5.2, §7): one name at least with fallback, name unique per owner,
 * valid YouTube link.
 */
final class ExerciseTest extends KernelTestCase
{
    use CreatesExercises;
    use CreatesUsers;

    private User $coach;

    protected function setUp(): void
    {
        self::bootKernel();
        self::purgeTestExercises();
        $this->coach = self::createUser('coach@exercise.test', [User::ROLE_COACH]);
    }

    public function testNamesAndInstructionsFallBackOnTheOtherLanguage(): void
    {
        $onlyEn = new Exercise(null, Muscle::Back)->setNameEn('Pull Up')->setInstructionsEn('Chin over the bar.');
        $onlyFr = new Exercise(null, Muscle::Back)->setNameFr('Traction');
        $both = new Exercise(null, Muscle::Back)->setNameFr('Traction')->setNameEn('Pull Up');

        self::assertSame('Pull Up', $onlyEn->getName(Locale::Fr));
        self::assertSame('Chin over the bar.', $onlyEn->getInstructions(Locale::Fr));
        self::assertSame('Traction', $onlyFr->getName(Locale::En));
        self::assertNull($onlyFr->getInstructions(Locale::En));
        self::assertSame('Traction', $both->getName(Locale::Fr));
        self::assertSame('Pull Up', $both->getName(Locale::En));
    }

    public function testAGlobalExerciseShowsItsEnglishNameInParentheses(): void
    {
        $global = new Exercise(null, Muscle::Chest)->setNameFr('Développé couché')->setNameEn('Bench Press');
        $onlyEn = new Exercise(null, Muscle::Back)->setNameEn('Pull Up');
        $private = new Exercise(new User()->setEmail('coach@exercise-test.test'), Muscle::Chest)->setNameFr('Mon développé')->setNameEn('My press');

        self::assertSame('Développé couché (Bench Press)', $global->getDisplayName(Locale::Fr));
        self::assertSame('Bench Press', $global->getDisplayName(Locale::En), 'Not repeated when it is the name shown.');
        self::assertSame('Pull Up', $onlyEn->getDisplayName(Locale::Fr));
        self::assertSame('Mon développé', $private->getDisplayName(Locale::Fr), 'A private exercise is shown as its owner named it.');
    }

    public function testAtLeastOneNameIsRequired(): void
    {
        $exercise = new Exercise($this->coach, Muscle::Back)->setNameFr('   ')->setNameEn('');

        $violations = $this->validate($exercise);

        self::assertCount(1, $violations);
        self::assertSame('nameFr', $violations[0]->getPropertyPath());
        self::assertSame('Renseignez le nom en français ou en anglais.', $violations[0]->getMessage());
    }

    public function testTheDatabaseRejectsAnExerciseWithoutName(): void
    {
        try {
            $this->persist(new Exercise($this->coach, Muscle::Back));
            self::fail('The CHECK constraint should reject an exercise without name.');
        } catch (DriverException $e) {
            self::assertStringContainsStringIgnoringCase(Exercise::CHECK_NAME, $e->getMessage());
        }
    }

    public function testANameIsUniquePerOwner(): void
    {
        self::createExercise($this->coach, 'Pull Up', nameFr: 'Traction');
        $otherCoach = self::createUser('other-coach@exercise.test', [User::ROLE_COACH]);

        $sameOwner = new Exercise($this->coach, Muscle::Back)->setNameFr('Traction');
        $violations = $this->validate($sameOwner);
        self::assertCount(1, $violations);
        self::assertSame('nameFr', $violations[0]->getPropertyPath());
        self::assertSame('Un exercice porte déjà ce nom dans cette bibliothèque.', $violations[0]->getMessage());

        self::assertCount(0, $this->validate(new Exercise($otherCoach, Muscle::Back)->setNameFr('Traction')));
        self::assertCount(0, $this->validate(new Exercise(null, Muscle::Back)->setNameFr(self::GLOBAL_PREFIX.'Traction')));
    }

    public function testAGlobalNameIsUniqueAmongGlobalExercises(): void
    {
        self::createExercise(null, self::GLOBAL_PREFIX.'Pull Up');

        $violations = $this->validate(new Exercise(null, Muscle::Back)->setNameEn(self::GLOBAL_PREFIX.'Pull Up'));

        self::assertCount(1, $violations);
        self::assertSame('nameEn', $violations[0]->getPropertyPath());
        self::assertCount(0, $this->validate(new Exercise($this->coach, Muscle::Back)->setNameEn(self::GLOBAL_PREFIX.'Pull Up')));
    }

    public function testTheDatabaseRejectsADuplicateGlobalName(): void
    {
        self::createExercise(null, self::GLOBAL_PREFIX.'Pull Up');

        $this->expectException(UniqueConstraintViolationException::class);
        self::createExercise(null, self::GLOBAL_PREFIX.'Pull Up');
    }

    public function testTheDatabaseLetsAPrivateExerciseTakeAGlobalName(): void
    {
        $global = self::createExercise(null, self::GLOBAL_PREFIX.'Chin Up');

        $private = self::createExercise($this->coach, self::GLOBAL_PREFIX.'Chin Up');

        self::assertNotSame($global->getId(), $private->getId());
        self::assertNotNull($private->getId());
    }

    public function testTheYouTubeUrlMustBeAVideoLink(): void
    {
        $exercise = new Exercise($this->coach, Muscle::Back)->setNameEn('Pull Up');

        self::assertCount(0, $this->validate($exercise->setYoutubeUrl('https://youtu.be/H507axIk8vE')));
        self::assertSame('H507axIk8vE', $exercise->getVideo()?->id);

        $violations = $this->validate($exercise->setYoutubeUrl('https://vimeo.com/123456789'));
        self::assertCount(1, $violations);
        self::assertSame('youtubeUrl', $violations[0]->getPropertyPath());
        self::assertSame(YouTubeUrl::INVALID_YOUTUBE_URL_ERROR, $violations[0]->getCode());
        self::assertNull($exercise->getVideo());
    }

    public function testThePrimaryMuscleIsNotASecondaryMuscle(): void
    {
        $exercise = new Exercise($this->coach, Muscle::Back)
            ->setNameEn('Pull Up')
            ->setSecondaryMuscles([Muscle::Biceps, Muscle::Back, Muscle::Biceps]);

        self::assertSame([Muscle::Biceps, Muscle::Back], $exercise->getSecondaryMuscles(), 'Duplicates are dropped.');
        $violations = $this->validate($exercise);
        self::assertCount(1, $violations);
        self::assertSame('secondaryMuscles', $violations[0]->getPropertyPath());
    }

    public function testSecondaryMusclesRoundTripThroughTheDatabase(): void
    {
        $exercise = self::createExercise($this->coach, 'Pull Up', Muscle::Back);
        $exercise->setSecondaryMuscles([Muscle::Biceps, Muscle::Traps]);
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        $em->clear();

        $reloaded = $em->find(Exercise::class, $exercise->getId());

        self::assertSame([Muscle::Biceps, Muscle::Traps], $reloaded?->getSecondaryMuscles());
    }

    private function validate(Exercise $exercise): ConstraintViolationListInterface
    {
        return self::getContainer()->get(ValidatorInterface::class)->validate($exercise);
    }

    private function persist(Exercise $exercise): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($exercise);
        $em->flush();
    }
}
