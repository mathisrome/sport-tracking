<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * A submit button of a Live form is disabled by its own action only (docs/live-components.md, "Forms"):
 * `data-loading="action(save)|addAttribute(disabled)"`. Without `action(…)`, the validation of the field
 * being left disables it before the click is over, and nothing is saved.
 */
final class LiveFormArchitectureTest extends TestCase
{
    public function testASubmitButtonIsDisabledByItsOwnActionOnly(): void
    {
        $checked = 0;
        $breaches = [];
        foreach (new Finder()->files()->in(__DIR__.'/../../templates')->name('*.twig') as $file) {
            preg_match_all('/<(?:twig:Button|button)\b(?:[^>"]|"[^"]*")*>/', $file->getContents(), $buttons);
            foreach ($buttons[0] as $button) {
                if (!str_contains($button, 'type="submit"') || 1 !== preg_match('/data-loading="([^"]*)"/', $button, $loading)) {
                    continue;
                }
                ++$checked;
                foreach (explode(' ', $loading[1]) as $directive) {
                    if (str_ends_with($directive, 'addAttribute(disabled)') && !str_contains($directive, 'action(')) {
                        $breaches[] = $file->getRelativePathname().': '.$loading[0];
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $breaches, 'Name the action that disables the button: data-loading="action(save)|addAttribute(disabled)".');
    }
}
