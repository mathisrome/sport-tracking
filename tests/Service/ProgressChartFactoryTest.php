<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Dto\ProgressChart;
use App\Dto\ProgressWeek;
use App\Enum\WeightUnit;
use App\Service\ProgressChartFactory;
use App\ValueObject\Load;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\Chartjs\Model\Chart;

/**
 * A7 · What Chart.js receives to draw an exercise's progression (#38).
 */
final class ProgressChartFactoryTest extends KernelTestCase
{
    public function testAWeekWithoutASessionKeepsItsPlace(): void
    {
        $data = $this->draw([$this->week(0), $this->week(2, 900.0)], 'fr')->getData();

        self::assertSame(['1 juin', '8 juin', '15 juin'], $data['labels']);
        self::assertSame([['line', 'load', [80.0, null, 80.0]], ['bar', 'volume', [800.0, null, 900.0]]], array_map(
            static fn (array $dataset): array => [$dataset['type'], $dataset['yAxisID'], $dataset['data']],
            $data['datasets'],
        ));
        // The line goes over the week off.
        self::assertTrue($data['datasets'][0]['spanGaps']);
    }

    public function testTheLoadsAreInTheViewersUnitAndTheTextsInTheirLanguage(): void
    {
        $chart = $this->draw([$this->week(0)], 'en', WeightUnit::Lb);

        self::assertSame(['Jun 1'], $chart->getData()['labels']);
        self::assertSame([176.4], $chart->getData()['datasets'][0]['data']);
        self::assertSame('en', $chart->getOptions()['locale']);
    }

    /**
     * The volume is read from the length of its bars, the load from the slope of its line.
     */
    public function testEachMeasureHasItsOwnPlotAndOnlyTheVolumeStartsAtZero(): void
    {
        $scales = $this->draw([$this->week(0)], 'fr')->getOptions()['scales'];

        self::assertSame($scales['load']['stack'], $scales['volume']['stack']);
        self::assertGreaterThan($scales['volume']['stackWeight'], $scales['load']['stackWeight']);
        self::assertTrue($scales['volume']['beginAtZero']);
        self::assertFalse($scales['load']['beginAtZero']);
    }

    public function testLoadsOfZeroHaveNoNegativeGraduation(): void
    {
        $scales = $this->draw([$this->week(0, load: '0')], 'fr')->getOptions()['scales'];

        self::assertTrue($scales['load']['beginAtZero']);
    }

    #[DataProvider('spans')]
    public function testTheDotsGoWhenTheyWouldTouch(int $weeks, int $radius): void
    {
        $chart = $this->draw([$this->week(0), $this->week($weeks - 1)], 'fr');

        self::assertCount($weeks, $chart->getData()['labels']);
        self::assertSame($radius, $chart->getData()['datasets'][0]['pointRadius']);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function spans(): iterable
    {
        yield 'dots' => [29, 4];
        yield 'the line alone' => [30, 0];
    }

    private function week(int $index, float $volume = 800.0, string $load = '80'): ProgressWeek
    {
        return new ProgressWeek(new \DateTimeImmutable('2026-06-01')->modify(\sprintf('+%d weeks', $index)), $index, Load::fromInput($load, WeightUnit::Kg), $volume);
    }

    /**
     * @param non-empty-list<ProgressWeek> $weeks
     */
    private function draw(array $weeks, string $locale, WeightUnit $unit = WeightUnit::Kg): Chart
    {
        $container = self::getContainer();
        $container->get(LocaleSwitcher::class)->setLocale($locale);

        return $container->get(ProgressChartFactory::class)->create(new ProgressChart($weeks, false), $unit);
    }
}
