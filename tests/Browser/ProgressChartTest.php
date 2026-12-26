<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;

/**
 * A7, C2 · The curves of an exercise's progression and of the check-ins (Chart.js, progress_chart_controller.js): the line above them follows
 * the pointer and the arrow keys, and the canvas takes the design tokens' colours. browser.sportif's fixture sessions
 * are all of one week, so two more weeks and one without a session are added to the page before Chart.js reads it.
 */
final class ProgressChartTest extends BrowserTestCase
{
    private const string KEEP_CHART = "document.addEventListener('chartjs:connect', ({ detail: { chart } }) => { window.progressChart = chart; }, { capture: true });";

    public function testThePointerAndTheArrowKeysReadTheWeeksOfTheChart(): void
    {
        $this->page->addScript(self::KEEP_CHART.<<<'JS'
            document.addEventListener('chartjs:pre-connect', ({ detail: { config } }) => {
                const [load, volume] = config.data.datasets;
                config.data.labels = ['1', '2', '3', '4'];
                load.data = [70, 75, null, ...load.data];
                volume.data = [1, 1, null, ...volume.data];
            }, { capture: true });
            JS);
        $this->openProgress();

        $plot = $this->page->find('[data-test="progress-plot"]');
        $readout = $this->page->find('[data-test="progress-readout"]');
        $readout->assertContains('82,5 kg');
        $plot->evaluate(<<<'JS'
            (element) => {
                const last = element.querySelector('[data-progress-chart-target="point"]');
                for (const [index, load] of [[0, '70 kg'], [1, '75 kg']]) {
                    const week = last.cloneNode();
                    Object.assign(week.dataset, { index, load, date: `week ${index}`, volume: '1 kg', text: `week ${index}, ${load}` });
                    last.before(week);
                }
                last.dataset.index = '3';
                element.setAttribute('aria-valuemax', '3');
                element.setAttribute('aria-valuenow', '3');
            }
            JS);
        $active = fn (): array => $this->page->evaluate('() => window.progressChart.getActiveElements().map(({ index }) => index)');

        // Keyboard: one week at a time, stopping at both ends.
        $plot->focus();
        $this->page->press('ArrowLeft');
        $readout->assertContains('75 kg');
        $plot->assertAttribute('aria-valuetext', 'week 1, 75 kg');
        self::assertSame([1, 1], $active());
        $this->page->press('Home');
        $this->page->press('ArrowLeft');
        $readout->assertContains('70 kg');
        $plot->assertAttribute('aria-valuenow', '1');
        $this->page->press('End');
        $readout->assertContains('82,5 kg');

        // Pointer: the nearest week.
        $plot->evaluate("(element) => element.scrollIntoView({ block: 'center' })");
        $box = $plot->box();
        $weekOff = $box['x'] + $this->page->evaluate('() => window.progressChart.scales.x.getPixelForValue(2)');
        $this->page->moveMouse($weekOff - 5, $box['y'] + 20);
        $readout->assertContains('75 kg');
        $this->page->moveMouse($weekOff + 5, $box['y'] + 20);
        $readout->assertContains('82,5 kg');
        $this->page->moveMouse($box['x'] + $box['width'] * 0.02, $box['y'] + $box['height'] - 5);
        $readout->assertContains('70 kg');
        self::assertSame([0, 0], $active());
    }

    public function testTheChartTakesTheColoursOfTheAppearanceAlsoWhenItChanges(): void
    {
        $this->page->addScript(self::KEEP_CHART);
        $this->openProgress();

        $colours = fn (): array => $this->page->evaluate(<<<'JS'
            () => {
                const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
                const { options, scales } = window.progressChart;

                return [
                    [options.datasets.line.borderColor, options.datasets.bar.backgroundColor, scales.load.options.ticks.color, scales.x.options.ticks.color],
                    [token('--primary'), token('--chart-2'), token('--muted-foreground'), token('--muted-foreground')],
                ];
            }
            JS);
        [$light, $tokens] = $colours();
        self::assertSame($tokens, $light);
        $this->page->emulateColorScheme('dark');
        $this->page->waitUntil(static fn (): bool => $colours()[0] !== $light, 'other colours in the dark appearance');
        [$dark, $tokens] = $colours();
        self::assertSame($tokens, $dark);
    }

    public function testTheOpenTabAndThePickedExerciseComeBackOnReloadWhateverTheUrlHeldBefore(): void
    {
        $this->openAthlete();
        $this->page->open($this->page->path().'?tab=sessions');
        $this->page->find('[data-test="session-filters"] select')->select('completed');
        $this->page->waitForUrl('#session_status=completed#');

        $tab = $this->page->find('[data-test="athlete-tab-progress"]');
        $tab->click();
        $this->page->waitForUrl('#tab=progress#');
        $this->page->reload();
        $tab->assertAttribute('aria-selected', 'true');
        $this->page->find('[data-test="progress-chart"]')->assertVisible();
    }

    public function testACurveOfTheCheckInsReadsItsSessionsInATabOpenedAfterwards(): void
    {
        $this->openAthlete();
        $this->page->find('[data-test="athlete-tab-wellness"]')->click();

        $readout = $this->page->find('[data-test="wellness-curve-sleep"] [data-test="wellness-readout"]');
        $readout->assertContains('2/5, mauvais');
        $plot = $this->page->find('[data-test="wellness-curve-sleep"] [data-test="wellness-plot"]');
        // Drawn while its tab was closed, the canvas takes its place once shown.
        $this->page->waitUntil(static fn (): bool => $plot->evaluate("(element) => element.querySelector('canvas').clientWidth > 200"), 'the curve at its size');
        $plot->focus();
        $this->page->press('ArrowLeft');
        $readout->assertContains('5/5, très bon');
        // The other curves keep their own point.
        $this->page->find('[data-test="wellness-curve-energy"] [data-test="wellness-plot"]')->assertAttribute('aria-valuenow', '2');
    }

    public function testTheTabsOfAnAthleteFitOnTheNarrowestPhoneInFrench(): void
    {
        $this->useScreen(Screen::desktop(320, 667));
        $this->openAthlete();

        $tabs = $this->page->find('[data-test="athlete-tabs"] [role="tablist"]')->box();
        self::assertLessThanOrEqual(304, $tabs['x'] + $tabs['width']);
    }

    private function openProgress(): void
    {
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->page->open('/progress');
        $this->page->waitUntil(fn (): bool => $this->page->evaluate('() => undefined !== window.progressChart'), 'a chart');
    }

    private function openAthlete(): void
    {
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/coaching/athletes');
        $this->page->find('a[href*="/coaching/athletes/"]')->withText('Sportif')->first()->click();
        $this->page->waitForUrl('#^/coaching/athletes/\d+#');
        $this->page->waitUntilIdle();
    }
}
