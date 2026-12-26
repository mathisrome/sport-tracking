<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;

/**
 * "Mandatory RPE" on an athlete's page: the switch and its state never say something else than what is stored,
 * a save refused or lost by the network included (live_switch_controller.js). Left off at the end.
 */
final class AthleteRpeSettingTest extends BrowserTestCase
{
    private const string SAVE = '/_components/AthleteRpeSetting/save$';

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::COACH);
        $this->page->open('/coaching/athletes');
        $this->page->find('[data-test="athlete-table"] a[data-row-link]')->first()->click();
        $this->page->waitForUrl('#^/coaching/athletes/\d+$#');
        $this->page->waitUntilIdle();
        if ($this->page->evaluate('() => document.querySelector("[data-test=athlete-rpe-switch]").checked')) {
            $this->toggle()->click();
            $this->state()->assertText('Enregistré');
        }
    }

    public function testTheSwitchSaysWhereItsSaveIs(): void
    {
        $held = $this->page->holdAnswer(self::SAVE);
        $this->toggle()->click();
        $this->state()->assertText('Enregistrement…');
        $this->page->release($held);
        $this->state()->assertText('Enregistré');
        $this->toggle()->assertChecked();

        $this->page->reload();
        $this->toggle()->assertChecked();
        $this->toggle()->click();
        $this->state()->assertText('Enregistré');
        $this->page->reload();
        $this->toggle()->assertChecked(false);
    }

    public function testASaveLostByTheNetworkPutsTheSwitchBackAndTheNextOneWorks(): void
    {
        $offline = $this->page->abort(self::SAVE);
        $this->toggle()->click();
        $this->state()->assertText('Non enregistré : vérifiez votre connexion et réessayez.');
        $this->toggle()->assertChecked(false);
        $this->page->release($offline);

        $this->toggle()->click();
        $this->state()->assertText('Enregistré');
        $this->toggle()->assertChecked();
        $this->toggle()->click();
        $this->toggle()->assertChecked(false);
        $this->page->waitUntilIdle();
        $this->state()->assertText('Enregistré');
    }

    public function testASecondChangeLostByTheNetworkShowsWhatTheFirstOneStored(): void
    {
        $first = $this->page->holdAnswer(self::SAVE);
        $this->toggle()->click();
        $this->page->waitForRequests(self::SAVE, 1);
        $this->toggle()->click();
        $offline = $this->page->abort(self::SAVE);
        $this->page->release($first);

        $this->state()->assertText('Non enregistré : vérifiez votre connexion et réessayez.');
        $this->toggle()->assertChecked();
        $this->page->release($offline);
        $this->page->reload();
        $this->toggle()->assertChecked();
        $this->toggle()->click();
        $this->state()->assertText('Enregistré');
    }

    public function testARefusedSavePutsTheSwitchBack(): void
    {
        $this->page->fail(self::SAVE);
        $this->toggle()->click();
        $this->page->find('[data-test="live-error"]')->assertVisible();
        $this->page->find('[data-test="live-error"] button')->named('Fermer')->click();

        $this->state()->assertText('Non enregistré : vérifiez votre connexion et réessayez.');
        $this->toggle()->assertChecked(false);
    }

    private function toggle(): Locator
    {
        return $this->page->find('[data-test="athlete-rpe-switch"]');
    }

    /** The one state shown. */
    private function state(): Locator
    {
        return $this->page->find('[data-test="athlete-rpe"] [data-state]')->visible();
    }
}
