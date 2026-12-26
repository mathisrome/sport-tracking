<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\RpeRequirement;
use App\Tests\Support\CreatesCoachAthleteLinks;
use App\Tests\Support\CreatesUsers;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The RPE is mandatory as soon as the athlete or their current coach asked for it.
 */
final class RpeRequirementTest extends KernelTestCase
{
    use CreatesCoachAthleteLinks;
    use CreatesUsers;

    private User $coach;
    private User $athlete;
    private RpeRequirement $requirement;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->coach = self::createUser('coach@rpe-requirement.test', [User::ROLE_COACH]);
        $this->athlete = self::createUser('athlete@rpe-requirement.test', [User::ROLE_ATHLETE]);
        $this->requirement = self::getContainer()->get(RpeRequirement::class);
    }

    #[TestWith([false, false, false], 'nobody')]
    #[TestWith([true, false, true], 'the coach')]
    #[TestWith([false, true, true], 'the athlete')]
    #[TestWith([true, true, true], 'both')]
    public function testEitherOfThemMakesItMandatory(bool $coach, bool $athlete, bool $expected): void
    {
        $this->requirement->saveCoachChoice(self::createActiveLink($this->coach, $this->athlete), $coach);
        $this->athlete->setRpeRequired($athlete);

        self::assertSame($expected, $this->requirement->isRequiredFor($this->athlete));
        self::assertSame($coach, $this->requirement->isRequiredByCoach($this->athlete));
    }

    public function testAnAthleteWithoutACoachDecidesAlone(): void
    {
        self::assertFalse($this->requirement->isRequiredFor($this->athlete));

        $this->athlete->setRpeRequired(true);
        self::assertTrue($this->requirement->isRequiredFor($this->athlete));
    }

    public function testTheCoachsChoiceEndsWithTheLink(): void
    {
        $link = self::createActiveLink($this->coach, $this->athlete);
        $this->requirement->saveCoachChoice($link, true);
        $link->end();
        self::getContainer()->get(EntityManagerInterface::class)->flush();

        self::assertFalse($this->requirement->isRequiredFor($this->athlete));

        $this->athlete->setRpeRequired(true);
        self::assertTrue($this->requirement->isRequiredFor($this->athlete), 'The choice of the profile stays.');
    }
}
