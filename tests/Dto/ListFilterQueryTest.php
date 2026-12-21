<?php

declare(strict_types=1);

namespace App\Tests\Dto;

use App\Dto\AthleteFilter;
use App\Dto\ExerciseFilter;
use App\Dto\ProgramFilter;
use App\Dto\UserFilter;
use App\Enum\AthleteSort;
use App\Enum\ExerciseScope;
use App\Enum\ExerciseSort;
use App\Enum\Muscle;
use App\Enum\ProgramSort;
use App\Enum\ProgramStatus;
use App\Enum\Role;
use App\Enum\SortDirection;
use App\Enum\UserSort;
use App\Enum\UserStatus;
use PHPUnit\Framework\TestCase;

/**
 * The query a list passes to its forms and actions (toQuery()): the filters set, the order as a pair
 * once it is not the default one, nothing for a bare list.
 */
final class ListFilterQueryTest extends TestCase
{
    public function testABareListHasNoQuery(): void
    {
        self::assertSame([], new ExerciseFilter(' ')->toQuery(), 'A blank search is no filter.');
        self::assertSame([], new UserFilter()->toQuery());
        self::assertSame([], new ProgramFilter()->toQuery());
        self::assertSame([], new AthleteFilter()->toQuery());
    }

    public function testTheFiltersAndTheOrderAreKept(): void
    {
        self::assertSame(
            ['q' => 'squat', 'muscle' => 'quadriceps', 'scope' => 'private', 'sort' => 'muscle', 'direction' => 'desc'],
            new ExerciseFilter(' squat ', Muscle::Quadriceps, ExerciseScope::Private, ExerciseSort::PrimaryMuscle, SortDirection::Desc)->toQuery(),
        );
        self::assertSame(
            ['q' => 'nina', 'role' => 'ROLE_COACH', 'status' => 'inactive', 'sort' => 'name', 'direction' => 'desc'],
            new UserFilter('nina', Role::Coach, UserStatus::Inactive, UserSort::Name, SortDirection::Desc)->toQuery(),
        );
        self::assertSame(
            ['status' => 'draft', 'sort' => 'start', 'direction' => 'asc'],
            new ProgramFilter(status: ProgramStatus::Draft, direction: SortDirection::Asc)->toQuery(),
        );
    }

    /**
     * The list reads ?sort= through its sort() action, which resets the direction: a default direction
     * still goes with a column that isn't the default one.
     */
    public function testTheOrderGoesAsAPair(): void
    {
        self::assertSame(['sort' => 'name', 'direction' => 'desc'], new ProgramFilter(sort: ProgramSort::Name)->toQuery());
        self::assertSame(['sort' => 'email', 'direction' => 'asc'], new AthleteFilter(sort: AthleteSort::Email)->toQuery());
    }
}
