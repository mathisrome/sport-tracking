<?php

declare(strict_types=1);

namespace App\Tests\Browser;

use App\DataFixtures\BrowserWalkFixtures;
use App\Tests\Support\Browser\BrowserTestCase;
use App\Tests\Support\Browser\Screen;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The program editor on a phone, where its lines break: a value of an exercise's row ("Échauffement 1-2") never
 * breaks at its hyphen, and the fields of the panel stay level in both languages. On the program's own page, a long
 * exercise name wraps instead of being cut. On browser.coach's program for browser.sportif; it stores nothing.
 */
final class ProgramEditorPhoneTest extends BrowserTestCase
{
    protected function screen(): Screen
    {
        return Screen::phone();
    }

    #[TestWith(['fr'])]
    #[TestWith(['en'])]
    public function testValuesAndFieldsHoldOnTheirLine(string $locale): void
    {
        $this->logIn(BrowserWalkFixtures::COACH, $locale);
        $this->openProgram();
        if (!str_ends_with($this->page->path(), '/edit')) {
            $this->page->open($this->page->path().'/edit');
        }

        $meta = $this->page->find('[data-test="exercise-meta"]')->first();
        $meta->assertContains('1-2');
        // At every width a phone's column may have, the range is on one line, whatever markup holds it.
        self::assertSame([], $meta->widthsThatBreak('1-2', 120, 300));

        $this->page->find('[data-test="exercise-name"]')->first()->tap();
        $top = fn (string $field): float => $this->page->find("[name=\"prescription[$field]\"]")->box()['y'];
        $this->page->find('[name="prescription[targetRpe]"]')->assertVisible();
        self::assertEqualsWithDelta($top('percentRm'), $top('targetRpe'), 0.5);
        self::assertEqualsWithDelta($top('tempo'), $top('targetRpe'), 0.5);
    }

    public function testALongExerciseNameIsShownWholeOnTheProgram(): void
    {
        $this->logIn(BrowserWalkFixtures::ATHLETE);
        $this->openProgram();

        $name = $this->page->find('[data-test="exercise-name"]')->first();
        $name->assertVisible();
        self::assertFalse($name->evaluate(<<<'JS'
            (element) => {
                element.textContent = 'Développé incliné aux haltères en prise neutre avec pause en bas';

                return element.scrollWidth > element.clientWidth || element.scrollHeight > element.clientHeight;
            }
            JS));
        $this->page->assertNoSideScroll();
    }

    private function openProgram(): void
    {
        $this->page->open('/programs');
        $this->page->find('a')->named('Browser check')->click();
        $this->page->waitForUrl('#^/programs/\d+#');
        $this->page->waitUntilIdle();
    }
}
