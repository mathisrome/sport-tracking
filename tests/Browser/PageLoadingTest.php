<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * What a phone shows between a tap and the next page, in WebKit (an iPhone's Safari):
 * - a skeleton of the page when it is slow to answer (page_loading_controller.js), never Turbo's blue bar;
 * - a header title that stays hidden while the page's own <h1> is on screen (page_title_controller.js), also on the
 *   copy of a visited page Turbo shows while it loads.
 */
final class PageLoadingTest extends BrowserTestCase
{
    protected static function usesWebKit(): bool
    {
        return true;
    }

    protected function screen(): Screen
    {
        return Screen::phone();
    }

    public function testASlowPageShowsItsSkeletonNotTheBlueBar(): void
    {
        $this->openExercises();
        $held = $this->page->hold('^/programs$');
        $this->tab('programs')->tap();

        $this->skeleton()->assertVisible();
        $this->heading()->assertHidden();
        $this->page->find('[data-test="tab-bar"]')->assertVisible();
        // Turbo adds its bar 500 ms after the tap.
        $this->page->pause(700);
        $this->page->find('.turbo-progress-bar')->assertHidden();

        $this->page->release($held);
        $this->page->waitForUrl('#^/programs$#');
        $this->skeleton()->assertHidden();
        $this->heading()->assertVisible();
    }

    public function testTheSkipLinkMovesWithinThePageWithoutLoadingItAgain(): void
    {
        $this->openExercises();
        $this->page->hold('^/exercises$');
        $this->page->find('[data-test="skip-link"]')->focus();
        $this->page->press('Enter');
        $this->page->pause(700);

        self::assertStringEndsWith('#main', $this->page->url());
        $this->skeleton()->assertHidden();
        $this->heading()->assertVisible();
    }

    public function testASignedOutPageDimsWhileTheNextOneIsSlow(): void
    {
        $this->page->open('/login');
        $held = $this->page->hold('^/$');
        $this->page->find('header a[href="/"]')->tap();

        $this->page->find('main')->assertStyle('opacity', '0.5');
        $this->page->release($held);
        $this->page->find('main')->assertStyle('opacity', '1');
    }

    public function testSigningOutSlowlyShowsTheSkeletonAndALostNetworkTakesItAway(): void
    {
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/profile');
        $held = $this->page->holdThenAbort('^/logout$');
        $this->page->find('[data-test="profile-logout"] button')->tap();

        $this->skeleton()->assertVisible();
        $this->page->release($held);
        $this->skeleton()->assertHidden();
        $this->heading()->assertVisible();
    }

    public function testALinkWithinTheSamePageStartsNoWait(): void
    {
        $this->page->open('/login');
        $this->page->hold('^/login$');
        // No page has one that Turbo follows: the test adds its own.
        $this->page->evaluate("() => document.querySelector('main form').insertAdjacentHTML('beforeend', '<a href=\"#\">Here</a>')");
        $this->page->find('main a[href="#"]')->tap();
        $this->page->pause(700);

        $this->page->find('main')->assertStyle('opacity', '1');
    }

    public function testChangingLanguageSlowlyDimsTheLoginPage(): void
    {
        $this->page->open('/locale/fr');
        $held = $this->page->hold('^/locale/en$');
        $this->page->find('[data-test="locale-switcher"] button[lang="en"]')->tap();

        $this->page->find('main')->assertStyle('opacity', '0.5');
        $this->page->release($held);
        $this->page->find('html')->assertAttribute('lang', 'en');
        $this->page->find('main')->assertStyle('opacity', '1');
    }

    public function testTheSkeletonLeavesNoTraceOnThePageLeftNorOnItsScroll(): void
    {
        $this->openExercises();
        $this->page->evaluate('() => window.scrollTo(0, 300)');
        $this->title()->assertNoAttribute('aria-hidden', 'true');
        $held = $this->page->hold('^/programs$');
        $this->tab('programs')->tap();
        $this->skeleton()->assertInViewport();
        $this->title()->assertHidden();
        $this->page->release($held);
        $this->page->waitForUrl('#^/programs$#');
        $this->skeleton()->assertHidden();
        // The new page's own scroll event, one frame later in WebKit: gone back before it, Turbo would take it for
        // the scroll of the page returned to. Nobody is that fast.
        $this->page->evaluate('() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)))');

        $this->page->back();
        $this->page->waitForUrl('#^/exercises$#');
        $this->heading()->assertStyle('visibility', 'visible');
        $this->skeleton()->assertHidden();
        $this->page->waitUntil(fn (): bool => 300 === $this->page->evaluate('() => window.scrollY'), 'the page scrolled where it was left');
        $this->title()->assertNoAttribute('aria-hidden', 'true');
    }

    #[TestWith([0])]
    #[TestWith([300])]
    public function testTheHeaderTitleDoesNotFlashOnAPageSeenBefore(int $scrolled): void
    {
        $this->openExercises();
        $this->page->evaluate('(top) => window.scrollTo(0, top)', $scrolled);
        if ($scrolled > 0) {
            $this->title()->assertStyle('opacity', '1');
        }
        $this->tab('programs')->tap();
        $this->page->waitForUrl('#^/programs$#');
        $this->page->waitUntilIdle();

        // The highest opacity of the header's title over the frames drawn from now on, whichever page is shown.
        $this->page->evaluate(<<<'JS'
            () => {
                window.titleOpacity = 0;
                const watch = () => {
                    const title = document.querySelector('[data-page-title-target="title"]');
                    window.titleOpacity = Math.max(window.titleOpacity, title ? Number(getComputedStyle(title).opacity) : 0);
                    requestAnimationFrame(watch);
                };
                watch();
            }
            JS);
        $held = $this->page->hold('^/exercises$');
        $this->tab('exercises')->tap();
        // Turbo's copy of the page, shown while it loads: there at once, so no skeleton over it.
        $this->page->find('html[data-turbo-preview]')->assertCount(1);
        $this->page->pause(700);
        $this->skeleton()->assertHidden();
        $this->page->release($held);
        $this->page->find('html[data-turbo-preview]')->assertCount(0);
        $this->page->waitUntilIdle();

        self::assertEquals(0, $this->page->evaluate('() => window.titleOpacity'));
        $this->title()->assertAttribute('aria-hidden', 'true');
    }

    private function openExercises(): void
    {
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/exercises');
    }

    private function tab(string $name): Locator
    {
        return $this->page->find("[data-test=\"tab-$name\"]");
    }

    private function skeleton(): Locator
    {
        return $this->page->find('[data-test="page-skeleton"]');
    }

    private function heading(): Locator
    {
        return $this->page->find('main h1');
    }

    private function title(): Locator
    {
        return $this->page->find('[data-page-title-target="title"]');
    }
}
