<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A click on "Save" right after a field was edited saves: the press leaves the field, whose validation must not
 * disable the button (data-loading) nor move it from under the pointer (submit_press_controller.js) before the click
 * is over. Nothing stays saved but a session's note: each save is answered here with an error, or refused for its
 * value; the set is deleted.
 */
final class SaveAfterEditTest extends BrowserTestCase
{
    /** @return iterable<string, array{string, callable(self): void, string, 3?: string, 4?: string}> component, opening, field, action, value */
    public static function forms(): iterable
    {
        yield 'ProfileForm' => ['ProfileForm', static fn (self $test) => $test->openForm(BrowserWalkFixtures::ATHLETE, '/profile'), '#profile_firstName'];
        yield 'UserForm' => ['UserForm', static fn (self $test) => $test->openUserForm(), '#user_firstName'];
        yield 'ExerciseForm' => ['ExerciseForm', static fn (self $test) => $test->openForm(BrowserWalkFixtures::COACH, '/exercises/new'), '#exercise_nameFr'];
        yield 'ProgramForm' => ['ProgramForm', static fn (self $test) => $test->openForm(BrowserWalkFixtures::COACH, '/programs/new'), '#program_name'];
        yield 'InvitationForm' => ['InvitationForm', static fn (self $test) => $test->openForm(BrowserWalkFixtures::COACH, '/coaching/athletes/invite'), '#invitation_email', 'invite'];
        yield 'SetLogForm' => ['SetLogForm', static fn (self $test) => $test->openSession(), 'input[data-test="set-reps"]', 'save', '9'];
        yield 'SessionFeedbackForm' => ['SessionFeedbackForm', static fn (self $test) => $test->openFeedback(), '[name="session_feedback[note]"]'];
    }

    /** @param callable(self): void $open */
    #[DataProvider('forms')]
    public function testAClickRightAfterAnEditSavesIt(string $component, callable $open, string $field, string $action = 'save', string $value = 'modification'): void
    {
        $open($this);
        // A field's validation still under way when the press ends, however fast the server.
        $this->page->delay("/_components/$component$", 500);
        $this->page->fail("/_components/$component/$action$");
        $this->page->find($field)->first()->fill($value);
        $this->page->find('form')->having($field)->first()->find('button[type="submit"]')->pressDuring(fn () => $this->page->pause(150));

        $this->page->waitForRequests("/_components/$component/$action$", 1);
        $saves = $this->page->requests("/_components/$component/$action$");
        self::assertCount(1, $saves);
        self::assertStringContainsString($value, $saves[0]['body']);
    }

    public function testAnErrorThatGoesAwayDoesNotTakeTheButtonFromUnderThePointer(): void
    {
        $this->openUserForm();
        $this->page->fail('/_components/UserForm/save$');
        $email = $this->page->find('#user_email');
        $email->fill('pas-un-email');
        $email->blur();
        $this->page->find('[data-slot="field"]')->having('#user_email')->assertAttribute('data-invalid', 'true');
        $this->page->waitUntilIdle();

        $email->fill('nouveau@example.test');
        // Long enough for a validation to come back, were the field left by the press.
        $this->userFormButton()->pressDuring(fn () => $this->page->pause(1500));
        $this->page->waitForRequests('/_components/UserForm/save$', 1);
        $saves = $this->page->requests('/_components/UserForm/save$');
        self::assertCount(1, $saves);
        self::assertStringContainsString('nouveau@example.test', $saves[0]['body']);
    }

    public function testAClickDuringAValidationWaitsForItAndADoubleClickSavesOnce(): void
    {
        $this->openUserForm();
        $held = $this->page->hold('/_components/UserForm$');
        $this->page->find('#user_email')->fill('pas-un-email');
        $this->page->find('#user_email')->blur();
        $this->page->waitForRequests('/_components/UserForm$', 1);
        $this->userFormButton()->assertEnabled();
        $this->userFormButton()->click(times: 2);
        $this->page->release($held);

        // Refused: the focus goes to the first invalid field once the save is answered, not the validation.
        $this->page->find('#user_firstName')->assertFocused();
        $this->page->waitUntilIdle();
        self::assertCount(1, $this->page->requests('/_components/UserForm/(save|_batch)$'));
    }

    public function testAClickOnDeleteRightAfterAnEditDeletesTheSet(): void
    {
        $this->openSession();
        $row = $this->page->find('[data-test^="set-work-"]')->last();
        // Already logged when a run that failed left it there.
        if (0 === $row->find('[data-test="set-edit"]')->count()) {
            $row->find('input[data-test="set-reps"]')->fill('8');
            $row->find('input[data-test="set-load"]')->fill('20');
            $row->find('input[data-test="set-rpe"]')->fill('8');
            $row->find('[data-test="set-validate"]')->click();
        }
        $row->find('[data-test="set-edit"]')->click();
        $row->find('[data-test="set-remove"]')->assertVisible();
        $this->page->delay('/_components/SetLogForm$', 500);
        $row->find('input[data-test="set-reps"]')->fill('9');
        $row->find('[data-test="set-remove"]')->pressDuring(fn () => $this->page->pause(150));

        $row->find('[data-test="set-remove"]')->assertCount(0);
        $row->find('input[data-test="set-reps"]')->assertValue('');
    }

    public function testAClickOnAddASetRightAfterTheNoteWasTypedAddsOneEvenClickedTwice(): void
    {
        $this->openSession();
        $held = $this->page->hold('/_components/SessionExerciseCard/saveNote$');
        $this->page->fail('/_components/SessionExerciseCard/(addSet|_batch)$');
        $this->page->find('[data-test="exercise-note"]')->first()->fill('Note '.microtime());
        $this->clickTwiceWhileHeld($this->page->find('[data-test="exercise-add-set"]')->first(), $held);

        $this->assertSentOnce('/_components/SessionExerciseCard', 'addSet');
    }

    public function testAClickOnAddADayRightAfterTheCurrentOneWasRenamedAddsOneEvenClickedTwice(): void
    {
        $this->openProgramEditor();
        $held = $this->page->hold('/_components/ProgramDays/save$');
        $this->page->fail('/_components/ProgramDays/(add|_batch)$');
        // Trimmed by the server: the day keeps its name.
        $name = $this->page->find('[data-test="day-form"] input[type="text"]');
        $name->focus();
        $this->page->press('End');
        $this->page->type(' ');
        $this->clickTwiceWhileHeld($this->page->find('[data-test="day-add"]'), $held);

        $this->assertSentOnce('/_components/ProgramDays', 'add');
    }

    public function testASecondClickIsDroppedOnTheButtonsThatDataLoadingDisablesNotOnTheOthers(): void
    {
        $this->openForm(BrowserWalkFixtures::ATHLETE, '/profile');
        // On two buttons added here: the fixtures' day has one exercise, without "Move down" arrows.
        self::assertSame([false, true], $this->page->evaluate(<<<'JS'
            () => {
                const root = document.querySelector('[data-controller~="live"]');
                root.insertAdjacentHTML('beforeend', '<button type="button" data-live-action-param="move">x</button><button type="button" data-live-action-param="add" data-loading="action(add)|addAttribute(disabled)">x</button>');
                root.__component.pendingActions.push({ name: 'move', args: {} }, { name: 'add', args: {} });

                return ['move', 'add'].map((name) => {
                    const button = root.querySelector(`[data-live-action-param="${name}"]`);
                    button.click();

                    return !button.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
                });
            }
            JS));
    }

    public function testADoubleClickOnTheConfirmationDeletesTheDayOnce(): void
    {
        $this->openProgramEditor();
        $this->page->fail('/_components/ProgramDays/(remove|_batch)$');
        $this->page->find('[data-test="day-remove"]')->click();
        $this->page->find('[data-test="day-remove-confirm"]')->click(times: 2);

        $this->assertSentOnce('/_components/ProgramDays', 'remove');
    }

    private function openForm(string $email, string $path): void
    {
        $this->logIn($email);
        $this->page->open($path);
    }

    private function openUserForm(): void
    {
        $this->openForm(BrowserWalkFixtures::ADMIN, '/admin/users/new');
    }

    private function openSession(): void
    {
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->resumeSession();
    }

    private function openFeedback(): void
    {
        $this->openForm(BrowserWalkFixtures::ATHLETE, '/sessions?status=completed');
        $this->page->find('[data-test="history-open"]')->first()->click();
        $this->page->waitForUrl('#/recap#');
        $this->page->waitUntilIdle();
    }

    private function openProgramEditor(): void
    {
        $this->openForm(BrowserWalkFixtures::COACH, '/programs');
        $this->page->find('a[href$="/edit"]')->first()->click();
        $this->page->waitForUrl('#^/programs/\d+/edit#');
        $this->page->waitUntilIdle();
    }

    private function userFormButton(): Locator
    {
        return $this->page->find('form')->having('#user_email')->find('button[type="submit"]');
    }

    /** The second click comes before the first has left: a request sent before it is still held. */
    private function clickTwiceWhileHeld(Locator $button, string $held): void
    {
        $button->pressDuring(fn () => $this->page->pause(150));
        $button->click();
        $this->page->release($held);
    }

    private function assertSentOnce(string $component, string $action): void
    {
        $this->page->waitForRequests("$component/($action|_batch)$", 1);
        $this->page->pause(500);
        self::assertSame(["$component/$action"], array_column($this->page->requests("$component/($action|_batch)$"), 'path'));
    }
}
