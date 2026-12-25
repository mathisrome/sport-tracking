<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;

/**
 * A Live Component request the server refuses: a short dialog that offers to reload the page, not the whole error
 * page in a frame over it (assets/live_error.js). On browser.coach's program; nothing is saved.
 */
final class LiveErrorTest extends BrowserTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/programs');
        $this->page->find('a[href$="/edit"]')->first()->click();
        $this->page->waitForUrl('#^/programs/\d+/edit$#');
        $this->page->waitUntilIdle();
    }

    public function testARefusedActionOffersToReloadThePageWhichThenWorks(): void
    {
        $rule = $this->refuseAdds();
        $this->assertAddRefused();
        $this->page->release($rule);

        $dialog = $this->dialog();
        $dialog->assertVisible();
        self::assertSame(1, $this->page->find('[role="alertdialog"], dialog')->visible()->named("L'action n'a pas abouti")->count());
        $this->page->find('#live-component-error')->assertCount(0);

        $this->page->evaluate('() => { window.beforeReload = true; }');
        $dialog->find('button')->named('Recharger la page')->click();
        $this->page->waitUntil(fn (): bool => $this->page->evaluate('() => !window.beforeReload'), 'the page loaded again');
        $this->page->waitUntilIdle();
        $dialog->assertHidden();
        $selected = $this->page->waitForAnswer('/_components/ProgramDays/select$', fn () => $this->page->find('[data-test^="day-tab-"]')->first()->click());
        self::assertSame(200, $selected['status']);
    }

    public function testTheDialogClosesWithoutLeavingThePage(): void
    {
        $this->refuseAdds();
        $this->assertAddRefused();

        $dialog = $this->dialog();
        $dialog->find('button')->named('Fermer')->click();
        $dialog->assertHidden();
        $this->assertAddRefused();
        $dialog->assertVisible();
        $this->page->press('Escape');
        $dialog->assertHidden();
    }

    private function dialog(): Locator
    {
        return $this->page->find('[data-test="live-error"]');
    }

    /** As on a page rendered before a deployment that signs the props otherwise: the server answers 400. */
    private function refuseAdds(): string
    {
        return $this->page->rewrite('/_components/ProgramDays/add$', '"@checksum":"[^"]+"', '"@checksum":"before-the-deployment"');
    }

    private function assertAddRefused(): void
    {
        $refused = $this->page->waitForAnswer('/_components/ProgramDays/add$', fn () => $this->page->find('[data-test="day-add"]')->click());
        self::assertSame(400, $refused['status']);
    }
}
