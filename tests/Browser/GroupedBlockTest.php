<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;

/**
 * A4 · A grouped block (#22): its cards and its rounds are separate Live Components, kept in step by events (an
 * exercise skipped leaves the rounds, a set deleted takes its added row with it), and a value typed in a round
 * survives their re-renders. On browser.superset's session: A has 3 sets and no rest, B has 2 sets and 90 s, C is a
 * block of its own. Each test leaves the session as it found it.
 */
final class GroupedBlockTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->logIn(BrowserWalkFixtures::SUPERSET);
        $this->resumeSession();
    }

    public function testASupersetIsEnteredRoundByRound(): void
    {
        $letters = $this->test('round-step-letter');
        $letters->assertText(['A', 'B', 'A', 'B', 'A']);
        $this->step(1, 1)->find('[data-test="round-step-transition"]')->assertText('Enchaîner avec B');
        $this->step(2, 1)->find('[data-test="round-step-transition"]')->assertText('Repos : 1 min 30');
        $this->page->assertNoSideScroll();
        $this->page->find('[data-test="session-rounds"] button, [data-test="exercise-menu"]')->visible()->assertTouchTargets();

        // Skipping B from its card takes it out of the rounds; what was typed for A stays.
        $this->set('reps')->fill('12');
        $menuB = $this->test('exercise-menu')->nth(1);
        $skip = $this->test('exercise-skip')->visible();
        $unskip = $this->test('exercise-unskip')->visible();
        $menuB->tap();
        $skip->tap();
        $letters->assertText(['A', 'A', 'A']);
        $this->page->find('[role="menu"]')->visible()->assertCount(0);
        $this->set('reps')->assertValue('12');
        $menuB->tap();
        $unskip->tap();
        $letters->assertText(['A', 'B', 'A', 'B', 'A']);
        $this->set('reps')->assertValue('12');

        // Values typed for B, not validated: skipping it asks first, and keeps them when refused.
        $this->set('reps', 2, 1)->fill('9');
        $menuB->tap();
        $skip->tap();
        $this->page->answer(false);
        $this->set('reps', 2, 1)->assertValue('9');
        $letters->assertText(['A', 'B', 'A', 'B', 'A']);
        $skip->tap();
        $this->page->answer(true);
        $letters->assertText(['A', 'A', 'A']);
        $menuB->tap();
        $unskip->tap();

        // A set added to B lands in round 3, is logged, then deleted: its row goes away.
        $this->test('round-add-2')->tap();
        $letters->assertText(['A', 'B', 'A', 'B', 'A', 'B']);
        $this->log('10', 2, 3);
        $this->validate(2, 3);
        $this->test('round-remove-2-3')->assertCount(0);
        $this->set('edit', 2, 3)->tap();
        $this->set('remove', 2, 3)->tap();
        $letters->assertText(['A', 'B', 'A', 'B', 'A']);
        $this->test('round-add-2')->assertFocused();
    }

    public function testLeavingABlockWithValuesTypedButNotValidatedAsksFirst(): void
    {
        $reps = $this->test('set-reps')->first();
        $next = $this->test('workout-next');
        $previous = $this->test('workout-previous');

        $reps->fill('11');
        $next->tap();
        $this->page->answer(false);
        $this->test('workout-pause')->tap();
        $this->page->answer(false);
        $this->assertBlock(1);
        $reps->assertValue('11');
        $next->tap();
        $this->page->answer(true);
        $this->assertBlock(2);

        // A "Validate" refused leaves the values unsaved: "Skip" and the next block still ask.
        $previous->tap();
        $this->assertBlock(1);
        $this->set('reps')->fill('12');
        $this->set('validate')->tap();
        $this->set('errors')->assertVisible();
        $this->test('exercise-menu')->first()->tap();
        $this->test('exercise-skip')->visible()->tap();
        $this->page->answer(false);
        $this->set('reps')->assertValue('12');
        $this->page->press('Escape');
        $next->tap();
        $this->page->answer(false);

        // Once stored, nothing is lost: no question, nor after "Edit" without a change.
        $this->set('load')->fill('20');
        $this->set('rpe')->fill('8');
        $this->validate();
        $this->set('edit')->tap();
        $this->set('remove')->assertVisible();
        $next->tap();
        $this->assertBlock(2);
        $previous->tap();
        $this->assertBlock(1);
        $this->set('edit')->tap();
        $this->set('remove')->tap();
        $this->set('reps')->assertValue('');
        $next->tap();
        $this->assertBlock(2);

        // A set edited, then deleted: its row stays, empty, and nothing is lost. Same for a value erased.
        $this->logThenEdit();
        $this->set('remove')->tap();
        $this->set('reps')->assertValue('');
        $this->set('load')->fill('20');
        $this->set('load')->fill('');
        $next->tap();
        $this->assertBlock(2);

        // Nor while the answer to "Delete" is awaited.
        $this->logThenEdit();
        $held = $this->page->holdAnswer('/_components/SetLogForm/remove$');
        $this->set('remove')->tap();
        $this->page->waitUntil(fn (): bool => [] !== array_filter($this->page->requests('/SetLogForm/remove$'), static fn (array $request): bool => $request['answered'] ?? false), 'the set deleted by the server');
        $next->tap();
        $this->page->release($held);
        $this->assertBlock(2);

        // The fields of a stored set cleared, not validated: the correction would be lost, asked about.
        $this->logThenEdit();
        foreach (['reps', 'load', 'rpe'] as $field) {
            $this->set($field)->fill('');
        }
        $next->tap();
        $this->page->answer(false);
        // The errors of the emptied fields push "Delete" down when they come.
        $this->page->waitUntilIdle();
        $this->set('remove')->tap();
        $this->set('remove')->assertCount(0);
        $next->tap();
        $this->assertBlock(2);

        // An exercise alone, and the end of the session, ask too.
        $reps->fill('11');
        $this->test('workout-finish')->tap();
        $this->page->answer(false);
        $this->page->find('dialog[open]')->assertCount(0);
        $previous->tap();
        $this->page->answer(true);
        $this->assertBlock(1);
    }

    public function testTheKeyboardStaysOnTheRowValidatedOpenedOrDeleted(): void
    {
        $form = $this->step(1, 1)->find('form');

        // Validated from a field (Enter), then from the button: the row locks, "Edit" takes the focus.
        $this->log('12');
        $this->page->press('Enter');
        $this->set('edit')->assertFocused();
        // Opened: the form, not a field (a phone would bring up its keyboard); the first Tab reaches the reps.
        $this->page->press('Enter');
        $form->assertFocused();
        $this->page->press('Tab');
        $this->set('reps')->assertFocused();
        $this->set('validate')->focus();
        $this->page->press('Enter');
        $this->set('edit')->assertFocused();

        // Deleted: the row stays, empty, and keeps the focus.
        $this->page->press('Enter');
        $form->assertFocused();
        $this->set('remove')->focus();
        $this->page->press('Enter');
        $this->set('remove')->assertCount(0);
        $form->assertFocused();
        $this->set('reps')->assertValue('');

        // Added: the button pressed, disabled during the request, keeps the focus; then "Delete" gives it back.
        $add = $this->test('round-add-2');
        $add->focus();
        $this->page->press('Enter');
        $this->step(2, 3)->assertVisible();
        $add->assertFocused();
        $this->test('round-remove-2-3')->focus();
        $this->page->press('Enter');
        $this->step(2, 3)->assertCount(0);
        $add->assertFocused();

        // Already in the next set's field when the answer comes: the focus stays there.
        $this->log('12');
        $held = $this->page->hold('/_components/SetLogForm/save$');
        $this->set('validate')->tap();
        $this->set('reps', 2, 1)->focus();
        $this->page->release($held);
        $this->set('readonly')->assertVisible();
        $this->set('reps', 2, 1)->assertFocused();

        $this->set('edit')->tap();
        $this->set('remove')->tap();
        $this->set('reps')->assertValue('');

        // An exercise alone, skipped then resumed: each button takes the other's place, and its focus.
        $this->test('workout-next')->tap();
        $this->assertBlock(2);
        $this->test('exercise-skip')->focus();
        $this->page->press('Enter');
        $this->test('exercise-unskip')->assertFocused();
        $this->page->press('Enter');
        $this->test('exercise-skip')->assertFocused();
        $this->test('workout-previous')->tap();
        $this->assertBlock(1);
    }

    private function test(string $name): Locator
    {
        return $this->page->find("[data-test=\"$name\"]");
    }

    private function step(int $position, int $number): Locator
    {
        return $this->test("round-step-$position-$number");
    }

    /** A field or a button of a set, the first one's by default. */
    private function set(string $part, int $position = 1, int $number = 1): Locator
    {
        return $this->step($position, $number)->find("[data-test=\"set-$part\"]");
    }

    private function log(string $reps, int $position = 1, int $number = 1): void
    {
        $this->set('reps', $position, $number)->fill($reps);
        $this->set('load', $position, $number)->fill('20');
        $this->set('rpe', $position, $number)->fill('8');
    }

    /** Stores a set, until the rest timer it starts is there: its bar would come under the next tap. */
    private function validate(int $position = 1, int $number = 1): void
    {
        $this->set('validate', $position, $number)->tap();
        $this->set('readonly', $position, $number)->assertVisible();
        $this->page->waitUntilIdle();
    }

    /** Back on the first block, a set stored, then opened and changed. */
    private function logThenEdit(): void
    {
        $this->test('workout-previous')->tap();
        $this->assertBlock(1);
        $this->log('12');
        $this->validate();
        $this->set('edit')->tap();
        $this->set('remove')->assertVisible();
        $this->set('reps')->fill('9');
    }

    private function assertBlock(int $number): void
    {
        $this->test('workout-progress')->assertText("Bloc $number/2");
    }
}
