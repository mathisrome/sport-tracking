<?php

declare(strict_types=1);

namespace App\Tests\Support\Browser;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A test in a real browser (the `browsers` service), on the running dev stack and the accounts of
 * BrowserWalkFixtures: only for what a test without a browser can't see. The tests of a class share a browser,
 * emptied before each one. How to run them: docs/dev-environment.md, "Browser tests".
 */
abstract class BrowserTestCase extends KernelTestCase
{
    private const string RESULTS = __DIR__.'/../../Browser/results';

    /** The browser itself, kept from a test to the next. */
    private static ?Page $browser = null;

    protected Page $page;

    protected function setUp(): void
    {
        self::$browser ??= Page::start(static::usesWebKit());
        $this->page = self::$browser;
        $this->page->reset($this->screen());
    }

    protected function tearDown(): void
    {
        $status = $this->status();
        if ($status->isError() || $status->isFailure()) {
            $this->keepScreenshot();
            // Whatever state the failure left it in.
            $this->stopBrowser();
        }
        parent::tearDown();
    }

    public static function tearDownAfterClass(): void
    {
        self::stopBrowser();
        parent::tearDownAfterClass();
    }

    /** The screen of the class's tests; one test may start over on another with useScreen(). */
    protected function screen(): Screen
    {
        return Screen::desktop();
    }

    protected function useScreen(Screen $screen): void
    {
        $this->page->reset($screen);
    }

    /** An iPhone's Safari, for what it does otherwise than Chromium. */
    protected static function usesWebKit(): bool
    {
        return false;
    }

    protected function logIn(string $email, string $locale = 'fr'): void
    {
        $this->page->logIn($email, $locale);
    }

    /** The session in progress of the signed-in account, from its home page. */
    protected function resumeSession(): void
    {
        $this->page->open('/');
        $this->page->find('[data-test="workout-resume"]')->click();
        $this->page->waitForUrl('#^/sessions/\d+$#');
        $this->page->waitUntilIdle();
    }

    /** The last session completed by the signed-in account, open to corrections. */
    protected function openCorrection(): void
    {
        $this->page->open('/sessions?status=completed');
        $this->page->find('[data-test="history-open"]')->first()->click();
        $this->page->find('[data-test="workout-recap-detail"]')->click();
        $this->page->find('[data-test="workout-correction"]')->assertVisible();
        $this->page->waitUntilIdle();
    }

    private static function stopBrowser(): void
    {
        self::$browser?->client->quit();
        self::$browser = null;
    }

    /** Where a test keeps what it saw (git-ignored; the CI gives these files with a failed job). */
    protected function resultFile(string $suffix = ''): string
    {
        $name = new \ReflectionClass($this)->getShortName().'-'.$this->nameWithDataSet().('' === $suffix ? '' : "-$suffix");

        return self::RESULTS.'/'.preg_replace('/[^\w-]+/', '-', $name).'.png';
    }

    private function keepScreenshot(): void
    {
        try {
            $this->page->screenshot($this->resultFile());
        } catch (\Exception) {
            // The browser is gone, or a question is open: the failure's own message is what counts.
        }
    }
}
