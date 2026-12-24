<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\ProgramStatus;
use App\Enum\UserStatus;
use App\Enum\WorkoutSessionStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A status has the colour of its meaning, the same one on every page (docs/ux-guidelines.md, "Badges").
 */
final class BadgeVariantTest extends TestCase
{
    /**
     * @return iterable<string, array{ProgramStatus|WorkoutSessionStatus|UserStatus, string}>
     */
    public static function statuses(): iterable
    {
        yield 'draft program' => [ProgramStatus::Draft, 'outline'];
        yield 'active program' => [ProgramStatus::Active, 'success'];
        yield 'archived program' => [ProgramStatus::Archived, 'secondary'];
        yield 'session in progress' => [WorkoutSessionStatus::InProgress, 'info'];
        yield 'completed session' => [WorkoutSessionStatus::Completed, 'success'];
        yield 'abandoned session' => [WorkoutSessionStatus::Abandoned, 'warning'];
        yield 'active account' => [UserStatus::Active, 'success'];
        yield 'deactivated account' => [UserStatus::Inactive, 'destructive'];
    }

    #[DataProvider('statuses')]
    public function testAStatusHasTheColourOfItsMeaning(ProgramStatus|WorkoutSessionStatus|UserStatus $status, string $variant): void
    {
        self::assertSame($variant, $status->badgeVariant());
    }
}
