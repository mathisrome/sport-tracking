// Walk of every page in Chromium (the `browser` job of .github/workflows/ci.yaml): see
// pages.spec.mjs. The other specs run with it, in Chromium too but tab-bar-focus.spec.mjs and
// page-loading.spec.mjs (WebKit). In the Playwright image, on the Docker stack's network:
//
//   docker compose exec -T php bin/console doctrine:fixtures:load --group=browser --append -n
//   docker compose exec -T php bin/console debug:router --format=json > tests/Browser/routes.json
//   docker run --rm --ipc=host --network <compose project>_default -v "$PWD:/app" -w /app/tests/Browser \
//     mcr.microsoft.com/playwright:v<@playwright/test version of package.json>-noble \
//     sh -c 'npm ci --no-audit --no-fund && npx playwright test'
//
// BASE_URL (http://php by default: the php service seen from the stack's network) and ROUTES_FILE
// (routes.json next to this file) change through the environment. Results and the HTML report land in
// tests/Browser/results/ and tests/Browser/report/ (git-ignored).
import { availableParallelism } from 'node:os';
import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: '.',
    outputDir: './results',
    reporter: [['list'], ['html', { outputFolder: './report', open: 'never' }]],
    // One test walks every page of one account in one language: a minute isn't enough.
    timeout: 10 * 60 * 1000,
    fullyParallel: true,
    // No more than 4 at once, and half the CPUs: the browsers share the machine with the dev stack.
    workers: Math.min(4, Math.ceil(availableParallelism() / 2)),
    forbidOnly: !!process.env.CI,
    retries: 0,
    use: {
        baseURL: process.env.BASE_URL ?? 'http://php',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
        navigationTimeout: 30_000,
        actionTimeout: 10_000,
    },
});
