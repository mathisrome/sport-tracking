<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ProgressChart;
use App\Dto\ProgressWeek;
use App\Dto\WellnessCurve;
use App\Enum\WeightUnit;
use App\Enum\WellnessRating;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

/**
 * The Chart.js charts of what changes over time: an exercise's progression (A7), the load (line) above the
 * volume (bars), on one time axis and each with its own scale, and the ratings of a criterion of the check-ins (C2),
 * a line. Chart.js draws on a canvas, out of reach of the stylesheets:
 * progress_chart_controller.js gives it the colours and the font of the design tokens, and shows the
 * values of a point above the chart in place of Chart.js's tooltip.
 */
final readonly class ProgressChartFactory
{
    /** From this many weeks or sessions on, the dots would touch each other on a phone: the line alone. */
    private const int MAX_POINTS_WITH_DOTS = 30;

    private const string STACK = 'progress';

    public function __construct(
        private ChartBuilderInterface $chartBuilder,
        private LocaleSwitcher $localeSwitcher,
    ) {
    }

    /**
     * $unit is the viewer's, the one $progress was built with.
     */
    public function create(ProgressChart $progress, WeightUnit $unit): Chart
    {
        $weeks = array_column($progress->weeks, null, 'index');
        $labels = $loads = $volumes = [];
        // A week without a session keeps its place: no value, and the line goes over it.
        for ($index = 0; $index < $progress->span(); ++$index) {
            $week = $weeks[$index] ?? null;
            $labels[] = $this->label($progress->firstWeek()->monday->modify(\sprintf('+%d weeks', $index)));
            $loads[] = $week instanceof ProgressWeek ? (float) $week->topLoad->in($unit) : null;
            $volumes[] = $week?->volume;
        }

        return $this->chart($labels, [
            ['yAxisID' => 'load'] + $this->line($loads, $progress->span() < self::MAX_POINTS_WITH_DOTS),
            [
                'type' => Chart::TYPE_BAR,
                'yAxisID' => 'volume',
                'data' => $volumes,
                'maxBarThickness' => 24,
                'borderRadius' => 4,
            ],
        ], [
            // Stacked from the bottom up. The empty axis keeps the graduations of the other two apart.
            'volume' => ['beginAtZero' => true] + $this->axis(3),
            'gap' => ['axis' => 'y', 'position' => 'left', 'stack' => self::STACK, 'stackWeight' => 0.6, 'ticks' => ['display' => false], 'grid' => ['display' => false], 'border' => ['display' => false]],
            // Only as low as the loads need, their slope being what is read; never under zero.
            'load' => ['beginAtZero' => 0.0 === (float) max($loads)] + $this->axis(5),
        ]);
    }

    /**
     * One point per session with a check-in, evenly spaced; one that leaves $curve's criterion out keeps its place.
     * The scale is always the whole one, so that two criteria compare.
     */
    public function createWellness(WellnessCurve $curve): Chart
    {
        $withYear = $curve->dates[0]->format('Y') !== $curve->dates[\count($curve->dates) - 1]->format('Y');

        return $this->chart(
            array_map(fn (\DateTimeImmutable $date): string => $this->label($date, $withYear), $curve->dates),
            [$this->line(
                array_map(static fn (int $index): ?int => ($curve->ratings[$index] ?? null)?->value, array_keys($curve->dates)),
                // Without its dot, a single rating would not show at all.
                \count($curve->dates) < self::MAX_POINTS_WITH_DOTS || 1 === \count($curve->ratings),
            )],
            ['y' => ['min' => WellnessRating::VeryBad->value, 'max' => WellnessRating::VeryGood->value, 'ticks' => ['stepSize' => 1, 'autoSkip' => false]]],
        );
    }

    /**
     * @param list<string>                        $labels
     * @param list<array<string, mixed>>          $datasets
     * @param array<string, array<string, mixed>> $verticalAxes
     */
    private function chart(array $labels, array $datasets, array $verticalAxes): Chart
    {
        return $this->chartBuilder->createChart(Chart::TYPE_LINE)
            ->setData(['labels' => $labels, 'datasets' => $datasets])
            ->setOptions([
                'locale' => $this->localeSwitcher->getLocale(),
                'maintainAspectRatio' => false,
                'animation' => false,
                // Room for the dot of the last point.
                'layout' => ['padding' => ['right' => 8]],
                // The controller reads the pointer and the arrow keys.
                'events' => [],
                'plugins' => ['legend' => ['display' => false], 'tooltip' => ['enabled' => false], 'colors' => ['enabled' => false]],
                'scales' => ['x' => ['offset' => true, 'grid' => ['display' => false], 'ticks' => ['maxRotation' => 0, 'maxTicksLimit' => 6]]] + $verticalAxes,
            ]);
    }

    /**
     * A line that goes over the points without a value.
     *
     * @param list<float|int|null> $values
     *
     * @return array<string, mixed>
     */
    private function line(array $values, bool $dots): array
    {
        return [
            'type' => Chart::TYPE_LINE,
            'data' => $values,
            'spanGaps' => true,
            'borderWidth' => 2,
            'pointRadius' => $dots ? 4 : 0,
            'pointHoverRadius' => 6,
            'clip' => false,
        ];
    }

    /**
     * One of the two vertical axes, one above the other: $share is its part of the height. No title: the line
     * above the chart is its legend, and on a phone Chart.js would write it over the graduations.
     *
     * @return array<string, mixed>
     */
    private function axis(int $share): array
    {
        return [
            'axis' => 'y',
            'position' => 'left',
            'stack' => self::STACK,
            'stackWeight' => $share,
            // Not skipped by Chart.js, which decides on a height the stacked axis doesn't have yet.
            'ticks' => ['maxTicksLimit' => 5, 'autoSkip' => false],
        ];
    }

    /**
     * "22 déc." / "Dec 22", or "22 déc. 2026" / "Dec 22, 2026" when the points are of several years.
     */
    private function label(\DateTimeImmutable $date, bool $withYear = false): string
    {
        $locale = $this->localeSwitcher->getLocale();
        $pattern = new \IntlDatePatternGenerator($locale)->getBestPattern($withYear ? 'dMMMy' : 'dMMM');

        return (string) \IntlDateFormatter::formatObject($date, false === $pattern ? null : $pattern, $locale);
    }
}
