<?php

declare(strict_types=1);

namespace App\Tests\ValueResolver;

use App\Dto\AthleteFilter;
use App\Dto\ExerciseFilter;
use App\Dto\ProgramFilter;
use App\Dto\UserFilter;
use App\Enum\ExerciseSort;
use App\Enum\Muscle;
use App\Enum\ProgramSort;
use App\Enum\ProgramStatus;
use App\Enum\SortDirection;
use App\ValueResolver\ListQueryValueResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * A list's URL query read back into its filter DTO: the valid values are kept, a value typed by hand
 * that the DTO can't take is dropped (its default instead), never a 404.
 */
final class ListQueryValueResolverTest extends KernelTestCase
{
    public function testTheValidFiltersAreReadBack(): void
    {
        $filter = $this->resolve(ExerciseFilter::class, 'q=squat&muscle=quadriceps&sort=muscle&direction=desc');

        self::assertEquals(new ExerciseFilter('squat', Muscle::Quadriceps, null, ExerciseSort::PrimaryMuscle, SortDirection::Desc), $filter);
    }

    public function testAnInvalidValueIsDroppedAndTheOthersKept(): void
    {
        $filter = $this->resolve(ProgramFilter::class, 'q=bloc&status=bogus&sort=bogus&direction=desc');

        self::assertEquals(new ProgramFilter('bloc', null, ProgramSort::StartDate, SortDirection::Desc), $filter);
        self::assertEquals(new ProgramFilter(status: ProgramStatus::Active), $this->resolve(ProgramFilter::class, 'status=active&q[]=x'));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('invalidQueries')]
    public function testAnInvalidQueryGivesTheBareList(string $class, string $query): void
    {
        self::assertEquals(new $class(), $this->resolve($class, $query));
    }

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function invalidQueries(): iterable
    {
        yield 'exercises' => [ExerciseFilter::class, 'muscle=bogus&scope=x&sort=x&direction=x'];
        yield 'programs' => [ProgramFilter::class, 'status[]=active&sort=1'];
        yield 'users' => [UserFilter::class, 'role=ROLE_GOD&status=x&q[a]=b'];
        yield 'athletes' => [AthleteFilter::class, 'q[]=x&sort=x&direction=x'];
        yield 'nothing' => [ExerciseFilter::class, ''];
    }

    /**
     * @param class-string $class
     */
    private function resolve(string $class, string $query): object
    {
        $resolver = self::getContainer()->get(ListQueryValueResolver::class);
        $values = [...$resolver->resolve(Request::create('/?'.$query), new ArgumentMetadata('filter', $class, false, false, null))];
        self::assertCount(1, $values);

        return $values[0];
    }
}
