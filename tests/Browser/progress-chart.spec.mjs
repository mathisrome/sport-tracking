// A7 · The curves of an exercise's progression (Chart.js, progress_chart_controller.js), what PHP tests can't
// see: the line above them follows the pointer and the arrow keys, and the canvas takes the design tokens'
// colours. browser.sportif's fixture sessions are all of one week (BrowserWalkFixtures), so two more weeks
// and one without a session are added to the page before Chart.js reads it.
// Runs with the page walk (see playwright.config.mjs).
import { expect, test } from '@playwright/test';
import { ACCOUNTS, logIn } from './support/login.mjs';

test('athlete: the pointer and the arrow keys read the weeks of the chart', async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.addInitScript(() => {
        document.addEventListener('chartjs:pre-connect', ({ detail: { config } }) => {
            const [load, volume] = config.data.datasets;
            config.data.labels = ['1', '2', '3', '4'];
            load.data = [70, 75, null, ...load.data];
            volume.data = [1, 1, null, ...volume.data];
        }, { capture: true });
        document.addEventListener('chartjs:connect', ({ detail: { chart } }) => { window.progressChart = chart; }, { capture: true });
    });
    await logIn(page, ACCOUNTS.athlete);
    await page.goto('/progress');
    await page.waitForFunction(() => window.progressChart);

    const plot = page.locator('[data-test="progress-plot"]');
    const readout = page.locator('[data-test="progress-readout"]');
    await expect(readout).toContainText('82,5 kg');
    await plot.evaluate((element) => {
        const last = element.querySelector('[data-progress-chart-target="week"]');
        for (const [index, load] of [[0, '70 kg'], [1, '75 kg']]) {
            const week = last.cloneNode();
            Object.assign(week.dataset, { index, load, date: `week ${index}`, volume: '1 kg', text: `week ${index}, ${load}` });
            last.before(week);
        }
        last.dataset.index = '3';
        element.setAttribute('aria-valuemax', '3');
        element.setAttribute('aria-valuenow', '3');
    });
    const active = () => page.evaluate(() => window.progressChart.getActiveElements().map(({ index }) => index));

    // Keyboard: one week at a time, stopping at both ends.
    await plot.focus();
    await page.keyboard.press('ArrowLeft');
    await expect(readout).toContainText('75 kg');
    await expect(plot).toHaveAttribute('aria-valuetext', 'week 1, 75 kg');
    expect(await active()).toEqual([1, 1]);
    await page.keyboard.press('Home');
    await page.keyboard.press('ArrowLeft');
    await expect(readout).toContainText('70 kg');
    await expect(plot).toHaveAttribute('aria-valuenow', '1');
    await page.keyboard.press('End');
    await expect(readout).toContainText('82,5 kg');

    // Pointer: the nearest week. The chart is centred first: the debug toolbar covers the bottom of the window.
    await plot.evaluate((element) => element.scrollIntoView({ block: 'center' }));
    const box = await plot.boundingBox();
    const weekOff = box.x + await page.evaluate(() => window.progressChart.scales.x.getPixelForValue(2));
    await page.mouse.move(weekOff - 5, box.y + 20);
    await expect(readout).toContainText('75 kg');
    await page.mouse.move(weekOff + 5, box.y + 20);
    await expect(readout).toContainText('82,5 kg');
    await page.mouse.move(box.x + box.width * 0.02, box.y + box.height - 5);
    await expect(readout).toContainText('70 kg');
    expect(await active()).toEqual([0, 0]);
});

test('athlete: the chart takes the colours of the appearance, also when it changes', async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await page.addInitScript(() => document.addEventListener('chartjs:connect', ({ detail: { chart } }) => { window.progressChart = chart; }, { capture: true }));
    await logIn(page, ACCOUNTS.athlete);
    await page.goto('/progress');
    await page.waitForFunction(() => window.progressChart);

    const colours = () => page.evaluate(() => {
        const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
        const { options, scales } = window.progressChart;
        return {
            drawn: [options.datasets.line.borderColor, options.datasets.bar.backgroundColor, scales.load.options.ticks.color, scales.x.options.ticks.color],
            tokens: [token('--primary'), token('--chart-2'), token('--muted-foreground'), token('--muted-foreground')],
        };
    });
    const light = await colours();
    expect(light.drawn).toEqual(light.tokens);
    await page.emulateMedia({ colorScheme: 'dark' });
    await expect.poll(async () => (await colours()).drawn).not.toEqual(light.drawn);
    const dark = await colours();
    expect(dark.drawn).toEqual(dark.tokens);
});

test('coach: the open tab and the picked exercise come back on reload, whatever the URL held before', async ({ page }) => {
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await logIn(page, ACCOUNTS.coach);
    await page.goto('/coaching/athletes');
    await page.locator('a[href*="/coaching/athletes/"]').filter({ hasText: 'Sportif' }).first().click();
    await page.waitForURL(/\/coaching\/athletes\/\d+/);
    await page.goto(`${new URL(page.url()).pathname}?tab=sessions`);
    await page.locator('[data-test="session-filters"] select').selectOption('completed');
    await page.waitForURL(/session_status=completed/);

    await page.locator('[data-test="athlete-tab-progress"]').click();
    await expect(page).toHaveURL(/tab=progress/);
    await page.reload();
    await expect(page.locator('[data-test="athlete-tab-progress"]')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('[data-test="progress-chart"]')).toBeVisible();
});

test('coach: the tabs of an athlete fit on the narrowest phone, in French', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 667 });
    await page.route(/cdn\.jsdelivr\.net\/npm\/(frankenphp-hot-reload|idiomorph)/, (route) => route.fulfill({ contentType: 'text/javascript', body: '' }));
    await logIn(page, ACCOUNTS.coach, 'fr');
    await page.goto('/coaching/athletes');
    await page.locator('a[href*="/coaching/athletes/"]').filter({ hasText: 'Sportif' }).first().click();
    await page.waitForURL(/\/coaching\/athletes\/\d+/);

    const tabs = await page.locator('[data-test="athlete-tabs"] [role="tablist"]').boundingBox();
    expect(tabs.x + tabs.width).toBeLessThanOrEqual(304);
});
