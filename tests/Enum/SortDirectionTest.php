<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\AthleteSort;
use App\Enum\SortDirection;
use PHPUnit\Framework\TestCase;

final class SortDirectionTest extends TestCase
{
    public function testAClickOnTheSortedColumnFlipsTheDirection(): void
    {
        self::assertSame(SortDirection::Desc, SortDirection::afterClick(AthleteSort::Name, SortDirection::Asc, AthleteSort::Name));
        self::assertSame(SortDirection::Asc, SortDirection::afterClick(AthleteSort::Name, SortDirection::Desc, AthleteSort::Name));
    }

    public function testAClickOnAnotherColumnStartsWithItsOwnDirection(): void
    {
        self::assertSame(SortDirection::Desc, SortDirection::afterClick(AthleteSort::Name, SortDirection::Asc, AthleteSort::Since), 'Dates: newest first.');
        self::assertSame(SortDirection::Asc, SortDirection::afterClick(AthleteSort::Since, SortDirection::Asc, AthleteSort::Email), 'Text: A to Z.');
    }

    public function testAQuerySortsInTheSameDirection(): void
    {
        self::assertSame(\SortDirection::Ascending, SortDirection::Asc->forQuery());
        self::assertSame(\SortDirection::Descending, SortDirection::Desc->forQuery());
    }
}
