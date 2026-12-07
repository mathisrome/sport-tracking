<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use PHPat\Selector\ClassImplements;
use PHPat\Selector\Classname;
use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Rules of CLAUDE.md checked by PHPStan (phpat, registered in phpstan.dist.neon): a violation
 * breaks the pre-commit hook and the CI like a type error.
 *
 * Access rules phpat cannot express (the role a route requires, #[IsGranted] on Live Components,
 * CSRF on POST routes, the src/ layout) are in AccessControlArchitectureTest.
 *
 * An exception goes in the rule's excluding(), with its reason in because().
 */
final class ArchitectureRules
{
    private const array PERSISTENCE_SERVICES = [
        EntityManagerInterface::class,
        ObjectManager::class,
        ManagerRegistry::class,
    ];

    public function testControllersExtendAbstractController(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Controller'))
            ->should()->extend()
            ->classes(Selector::classname(AbstractController::class))
            ->because('controllers extend AbstractController (CLAUDE.md, "Conventions").');
    }

    public function testPersistenceGoesThroughServices(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App'))
            ->excluding(
                Selector::inNamespace('App\Service'),
                Selector::inNamespace('App\Repository'),
                Selector::inNamespace('App\DataFixtures'),
                // Tests set up and read their own data.
                Selector::inNamespace('App\Tests'),
            )
            ->shouldNotDependOn()
            ->classes(
                // The interfaces, and any class implementing them (EntityManager, the bundle's Registry…).
                ...array_map(static fn (string $class): Classname => Selector::classname($class), self::PERSISTENCE_SERVICES),
                ...array_map(static fn (string $class): ClassImplements => Selector::implements($class), self::PERSISTENCE_SERVICES),
            )
            ->because('only a service (App\Service) writes through the EntityManager, and a repository queries (fixtures aside): controllers, Live Components, forms, voters and listeners call a service (CLAUDE.md, "Conventions").');
    }

    public function testAdminControllersRequireARole(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Controller\Admin'))
            ->should()->applyAttribute()
            ->classes(Selector::classname(IsGranted::class))
            ->because('a controller of App\Controller\Admin carries #[IsGranted(\'ROLE_ADMIN\')] on the class (REVIEW.md, "Access control").');
    }

    public function testRepositoriesAreServiceEntityRepositories(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Repository'))
            ->should()->extend()
            ->classes(Selector::classname(ServiceEntityRepository::class))
            ->because('a repository extends ServiceEntityRepository.');
    }

    public function testVotersAreVoters(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Security\Voter'))
            ->should()->extend()
            ->classes(Selector::classname(Voter::class))
            ->because('rights on an entity go through a Voter (CLAUDE.md, "Directory structure").');
    }

    public function testValueObjectsAreReadonly(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\ValueObject'))
            ->should()->beReadonly()
            ->because('value objects are immutable (CLAUDE.md, "Conventions": readonly for DTOs and value objects).');
    }

    public function testEntitiesDoNotDependOnUpperLayers(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Entity'))
            ->shouldNotDependOn()
            ->classes(
                Selector::inNamespace('App\Controller'),
                Selector::inNamespace('App\Twig'),
                Selector::inNamespace('App\Form'),
                Selector::inNamespace('App\Service'),
                Selector::inNamespace('App\Security'),
            )
            ->because('an entity only knows the model (entities, enums, value objects, its repository): the logic lives in services.');
    }
}
