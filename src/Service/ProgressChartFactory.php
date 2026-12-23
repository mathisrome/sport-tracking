<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\ProgressChart;
use App\Dto\ProgressWeek;
use App\Enum\WeightUnit;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\UX\Chartjs\Builder\ChartBuilderInterface;
use Symfony\UX\Chartjs\Model\Chart;

/**
 * The Chart.js chart of an exercise's progression (A7): the load (line) above the volume (bars), on one
 * time axis and each with its own scale. Chart.js draws on a canvas, out of reach of the stylesheets:
 * progress_chart_controller.js gives it the colours and the font of the design tokens, and shows the
 * values of a week above the chart in place of Chart.js's tooltip.
 */
final readonly class ProgressChartFactory
{
    /** From this many weeks on, the dots would touch each other on a phone: the line alone. */
    private const int MAX_WEEKS_WITH_DOTS = 30;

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

        return $this->chartBuilder->createChart(Chart::TYPE_LINE)
            ->setData([
                'labels' => $labels,
                'datasets' => [
                    [
                        'type' => Chart::TYPE_LINE,
                        'yAxisID' => 'load',
                        'data' => $loads,
                        'spanGaps' => true,
                        'borderWidth' => 2,
                        'pointRadius' => $progress->span() < self::MAX_WEEKS_WITH_DOTS ? 4 : 0,
                        'pointHoverRadius' => 6,
                        'clip' => false,
                    ],
                    [
                        'type' => Chart::TYPE_BAR,
                        'yAxisID' => 'volume',
                        'data' => $volumes,
                        'maxBarThickness' => 24,
                        'borderRadius' => 4,
                    ],
                ],
            ])
            ->setOptions([
                'locale' => $this->localeSwitcher->getLocale(),
                'maintainAspectRatio' => false,
                'animation' => false,
                // Room for the dot of the last week.
                'layout' => ['padding' => ['right' => 8]],
                // The controller reads the pointer and the arrow keys.
                'events' => [],
                'plugins' => ['legend' => ['display' => false], 'tooltip' => ['enabled' => false], 'colors' => ['enabled' => false]],
                'scales' => [
                    'x' => ['offset' => true, 'grid' => ['display' => false], 'ticks' => ['maxRotation' => 0, 'maxTicksLimit' => 6]],
                    // Stacked from the bottom up. The empty axis keeps the graduations of the other two apart.
                    'volume' => ['beginAtZero' => true] + $this->axis(3),
                    'gap' => ['axis' => 'y', 'position' => 'left', 'stack' => self::STACK, 'stackWeight' => 0.6, 'ticks' => ['display' => false], 'grid' => ['display' => false], 'border' => ['display' => false]],
                    // Only as low as the loads need, their slope being what is read; never under zero.
                    'load' => ['beginAtZero' => 0.0 === (float) max($loads)] + $this->axis(5),
                ],
            ]);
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
     * "22 déc." / "Dec 22": a year at most is shown, so the day and the month are enough.
     */
    private function label(\DateTimeImmutable $monday): string
    {
        $locale = $this->localeSwitcher->getLocale();
        $pattern = new \IntlDatePatternGenerator($locale)->getBestPattern('dMMM');

        return (string) \IntlDateFormatter::formatObject($monday, false === $pattern ? null : $pattern, $locale);
    }
}
