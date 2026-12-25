<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Locator;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The program editor on a wide screen: the dialog that confirms a day's removal counts the exercises just added or
 * removed, the column headers sit above their values, with a mouse and on a touch screen (its buttons are wider), the
 * keyboard keeps its place when an exercise is removed or restored, and a percentage stays with its sign. On
 * browser.coach's own program: each test works on a day it adds, then removes.
 */
final class ProgramEditorTest extends BrowserTestCase
{
    private const string ADD = '/_components/ProgramDayExercises/add$';
    private const string REMOVE = '/_components/ProgramDayExercises/remove$';

    private int $days;

    public function testTheDialogThatRemovesADayCountsItsExercisesAsTheyAreNow(): void
    {
        $this->openNewDay();

        $this->assertRemovalSays('Ce jour ne contient aucun exercice.');
        $this->addExercise();
        $this->assertRemovalSays('Son exercice sera supprimé aussi.');
        $this->addExercise();
        $this->assertRemovalSays('Ses 2 exercices seront supprimés aussi.');
        $this->menus()->first()->click();
        $this->test('exercise-remove')->first()->click();
        $this->test('exercise-removed')->assertVisible();
        $this->assertRemovalSays('Son exercice sera supprimé aussi.');
        $this->test('exercise-undo')->click();
        $this->test('exercise-removed')->assertCount(0);
        $this->assertRemovalSays('Ses 2 exercices seront supprimés aussi.');

        $this->removeDay();
    }

    public function testTheFieldShowsThatTheExerciseIsBeingAdded(): void
    {
        $this->openNewDay();
        $field = $this->field();
        $spinner = $this->test('exercise-adding');

        $spinner->assertHidden();
        $held = $this->page->hold(self::ADD);
        $field->click();
        $this->page->find('[data-test^="exercise-option-"]')->first()->click();
        $spinner->assertVisible();
        $field->assertValue('');
        $this->page->release($held);
        $this->closePanel();
        $spinner->assertHidden();
        $field->assertValue('');

        // The field holds no choice: opened then left, it stays empty.
        $field->click();
        $this->page->press('Tab');
        $field->assertValue('');

        $this->removeDay();
    }

    public function testTheKeyboardKeepsItsPlaceWhenAnExerciseIsRemovedThenRestored(): void
    {
        $this->openNewDay();
        $this->addExercise();
        $this->addExercise();
        $field = $this->field();
        $menus = $this->menus();
        $undo = $this->test('exercise-undo');
        $field->assertValue('');

        // "Undo" takes the focus of the row gone; undone, the menu of the exercise restored takes it back.
        $menus->nth(1)->focus();
        $this->page->press('Enter');
        $this->page->press('End');
        $this->test('exercise-remove')->nth(1)->assertFocused();
        $this->page->press('Enter');
        $menus->assertCount(1);
        $undo->assertFocused();
        $field->assertValue('');
        $this->page->press('Enter');
        $menus->assertCount(2);
        $menus->nth(1)->assertFocused();
        $field->assertValue('');

        // Already typing in the field when the answer comes: the focus and the text stay there.
        $held = $this->page->hold(self::REMOVE);
        $menus->nth(1)->click();
        $this->test('exercise-remove')->nth(1)->click();
        $field->fill('dev');
        $this->page->release($held);
        $menus->assertCount(1);
        $field->assertFocused();
        $field->assertValue('dev');
        $this->page->press('Escape');

        // Already in another exercise's menu when the answer comes: the focus stays there.
        $undo->click();
        $menus->assertCount(2);
        $sent = \count($this->page->requests(self::REMOVE));
        $held = $this->page->hold(self::REMOVE);
        $menus->nth(1)->click();
        $this->test('exercise-remove')->nth(1)->click();
        $this->page->waitForRequests(self::REMOVE, $sent + 1);
        $menus->first()->focus();
        $this->page->press('Enter');
        $edit = $this->test('exercise-edit')->first();
        $edit->assertFocused();
        $this->page->release($held);
        $undo->assertVisible();
        $edit->assertFocused();
        $this->page->press('Escape');

        $this->removeDay();
    }

    public function testUndoComesIntoViewUnderAListLongerThanTheScreen(): void
    {
        $this->openNewDay();
        $this->addExercise();
        $this->addExercise();
        $menus = $this->menus();
        $undo = $this->test('exercise-undo');
        $this->page->resize(1280, 420);

        // With the focus.
        $menus->first()->focus();
        $menus->first()->evaluate("(menu) => menu.scrollIntoView({ block: 'end' })");
        $this->page->press('Enter');
        $this->page->press('End');
        $this->page->press('Enter');
        $undo->assertFocused();
        $undo->assertInViewport(whole: true);

        // With a pointer too: it is the only sign of the removal.
        $undo->click();
        $menus->assertCount(2);
        $menus->first()->evaluate("(menu) => menu.scrollIntoView({ block: 'end' })");
        $menus->first()->click();
        $this->test('exercise-remove')->first()->click();
        $undo->assertInViewport(whole: true);

        $this->removeDay();
    }

    #[TestWith(['fr'])]
    #[TestWith(['en'])]
    public function testAPercentageOfTheMaximumStaysWithItsSign(string $locale): void
    {
        $this->openNewDay($locale);
        $this->addExercise();
        $this->test('exercise-name')->first()->click();
        $this->page->find('[name="prescription[targetRpe]"]')->fill('8.5');
        $this->page->find('[name="prescription[percentRm]"]')->fill('75');
        $this->page->press('Enter');
        $cell = $this->test('exercise-intensity')->first();
        $cell->assertContains('75');
        $this->page->press('Escape');
        $this->test('exercise-panel')->assertCount(0);

        // From the first digit to the sign: one line, whatever width the column has.
        self::assertSame([], $cell->widthsThatBreak('75[^%]*%', 60, 160));

        $this->removeDay();
    }

    #[TestWith([false], 'a mouse')]
    #[TestWith([true], 'a touch screen')]
    public function testTheColumnHeadersSitAboveTheirValues(bool $touch): void
    {
        $this->useScreen(new Screen(1280, 900, touch: $touch, mobile: $touch));
        $this->openNewDay();
        $this->addExercise();
        self::assertSame($touch, $this->page->evaluate("() => matchMedia('(pointer: coarse)').matches"));

        // The columns of the header, then of the row: name, sets × reps, tempo, rest, intensity.
        $lefts = fn (string $row): array => $this->page->find($row)->first()->evaluate('(row) => [...row.children].slice(1, 6).map((cell) => Math.round(cell.getBoundingClientRect().left))');
        $this->test('exercise-columns')->assertVisible();
        self::assertSame($lefts('[data-test="exercise-rows"] > li'), $lefts('[data-test="exercise-columns"]'));

        $this->removeDay();
    }

    private function openNewDay(string $locale = 'fr'): void
    {
        $this->logIn(BrowserWalkFixtures::COACH, $locale);
        $this->page->open('/programs');
        $this->page->find('a')->named('Browser check (coach)')->click();
        $this->page->waitForUrl('#^/programs/\d+#');
        if (!str_ends_with($this->page->path(), '/edit')) {
            $this->page->open($this->page->path().'/edit');
        }
        $this->page->waitUntilIdle();
        $this->days = $this->tabs()->count();
        $this->test('day-add')->click();
        $this->tabs()->assertCount($this->days + 1);
        $this->test('exercises-empty')->assertVisible();
    }

    /** Adds the first exercise of the library, then closes its panel. */
    private function addExercise(): void
    {
        $this->field()->click();
        $this->page->find('[data-test^="exercise-option-"]')->first()->click();
        $this->closePanel();
    }

    private function closePanel(): void
    {
        $this->page->find('[name="prescription[sets]"]')->assertFocused();
        $this->page->press('Escape');
        $this->test('exercise-panel')->assertCount(0);
    }

    private function removeDay(): void
    {
        $this->test('day-remove')->click();
        $this->test('day-remove-confirm')->click();
        $this->tabs()->assertCount($this->days);
    }

    private function assertRemovalSays(string $text): void
    {
        $this->test('day-remove')->click();
        $dialog = $this->page->find('dialog')->having('[data-test="day-remove-confirm"]');
        $dialog->assertVisible();
        self::assertStringContainsString('Supprimer', (string) $dialog->evaluate('(dialog) => browserTest.name(dialog)'));
        $dialog->assertContains($text);
        $dialog->find('button')->named('Annuler')->click();
        $dialog->assertHidden();
    }

    private function test(string $name): Locator
    {
        return $this->page->find("[data-test=\"$name\"]");
    }

    private function field(): Locator
    {
        return $this->page->find('[data-add-exercise]');
    }

    private function menus(): Locator
    {
        return $this->test('exercise-menu');
    }

    private function tabs(): Locator
    {
        return $this->page->find('[role="tab"]')->visible();
    }
}
