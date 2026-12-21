<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The feedback rule of docs/ux-guidelines.md (§ 5, Apple HIG Writing) checked on the code: a constraint on
 * what a user types says what to enter, in their words, with its own translated message. Symfony's
 * defaults ("This value should not be blank.") say neither which field nor what to do.
 */
final class ValidationMessageArchitectureTest extends TestCase
{
    /** Constraints on typed text that must carry `message:`. */
    private const string CONSTRAINT = '/#\[Assert\\\\(NotBlank|Email)(\]|\((?![^)]*\bmessage:)[^)]*\)\])/';

    /** A number range on a form's data (src/Dto/): its message names the field and its bounds. */
    private const string RANGE = '/#\[Assert\\\\Range\((?![^]]*\bnotInRangeMessage:)/';

    public function testTypedFieldsCarryTheirOwnMessage(): void
    {
        $offenders = [];

        foreach (new Finder()->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $file) {
            foreach (explode("\n", $file->getContents()) as $number => $line) {
                $range = str_starts_with($file->getRelativePathname(), 'Dto') && preg_match(self::RANGE, $line);
                if (preg_match(self::CONSTRAINT, $line) || $range) {
                    $offenders[] = \sprintf('src/%s:%d %s', str_replace('\\', '/', $file->getRelativePathname()), $number + 1, trim($line));
                }
            }
        }

        self::assertSame([], $offenders, 'Give the constraint a message key in translations/validators.*.yaml that says what to enter.');
    }

    public function testThePatternCatchesADefaultMessage(): void
    {
        self::assertMatchesRegularExpression(self::CONSTRAINT, '    #[Assert\NotBlank]');
        self::assertMatchesRegularExpression(self::CONSTRAINT, '    #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]');
        self::assertDoesNotMatchRegularExpression(self::CONSTRAINT, "    #[Assert\\NotBlank(message: 'user.email.required')]");
        self::assertDoesNotMatchRegularExpression(self::CONSTRAINT, "    #[Assert\\NotBlank(message: 'set_log.load_required', normalizer: 'trim')]");
        self::assertMatchesRegularExpression(self::RANGE, '    #[Assert\\Range(min: 0, max: 200)]');
        self::assertDoesNotMatchRegularExpression(self::RANGE, "    #[Assert\\Range(notInRangeMessage: 'set_log.reps_range', min: 0, max: 200)]");
    }
}
