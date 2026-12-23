<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The writing rule of .claude/rules/writing-fr.md checked on the files themselves: no middle dot or decorative
 * symbol in the text the UI shows (templates, translations), in either language. Twig comments are
 * left out, they are never displayed.
 */
final class UiTextArchitectureTest extends TestCase
{
    private const string FORBIDDEN = '/[·✓✔⋮•→⇒]/u';

    public function testNoGeneratedLookingSymbolInTemplatesOrTranslations(): void
    {
        $root = \dirname(__DIR__, 2);
        $offenders = [];

        foreach (new Finder()->files()->in($root.'/templates')->name('*.twig') as $file) {
            $text = preg_replace('/\{#.*?#\}/s', '', $file->getContents()) ?? '';
            foreach (explode("\n", $text) as $line) {
                if (preg_match(self::FORBIDDEN, $line)) {
                    $offenders[] = 'templates/'.$file->getRelativePathname().': '.trim($line);
                }
            }
        }

        foreach (new Finder()->files()->in($root.'/translations')->name('*.yaml') as $file) {
            foreach (explode("\n", $file->getContents()) as $line) {
                if (preg_match(self::FORBIDDEN, $line)) {
                    $offenders[] = 'translations/'.$file->getRelativePathname().': '.trim($line);
                }
            }
        }

        self::assertSame([], $offenders, 'Separate facts with spacing, a comma or parentheses (.claude/rules/writing-fr.md).');
    }
}
