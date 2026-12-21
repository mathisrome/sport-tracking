<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * The feedback rule of docs/ux-guidelines.md (§ 4 and 5, Apple HIG Writing) checked on the code: a constraint
 * on what a user types says what to enter, in their words, with its own translated message. Symfony's
 * defaults ("This value should not be blank.") say neither which field nor what to do.
 *
 * - `NotBlank` and `Email`, anywhere in src/: a `message:`;
 * - `Range` on a form's data (src/Dto/): a `notInRangeMessage:`;
 * - `File` and `Image`, anywhere in src/: a `maxSizeMessage:` and an `uploadIniSizeErrorMessage:` (PHP's own limit).
 *
 * Attributes are read whole, over as many lines as they take.
 */
final class ValidationMessageArchitectureTest extends TestCase
{
    /** An #[Assert\…] attribute: its constraint, and its arguments with nested parentheses. */
    private const string ATTRIBUTE = '/#\[Assert\\\\(NotBlank|Email|Range|File|Image)\b(\((?:[^()]++|(?2))*\))?\]/';

    public function testTypedFieldsCarryTheirOwnMessage(): void
    {
        $offenders = [];

        foreach (new Finder()->files()->in(\dirname(__DIR__, 2).'/src')->name('*.php') as $file) {
            $path = 'src/'.str_replace('\\', '/', $file->getRelativePathname());
            foreach ($this->defaultMessages($file->getContents(), str_starts_with($path, 'src/Dto/')) as $line => $attribute) {
                $offenders[] = \sprintf('%s:%d %s', $path, $line, $attribute);
            }
        }

        self::assertSame([], $offenders, 'Give the constraint a message key in translations/validators.*.yaml that says what to enter.');
    }

    public function testTheScanCatchesADefaultMessageOverSeveralLines(): void
    {
        $code = <<<'PHP'
            #[Assert\NotBlank]
            #[Assert\Email(mode: Assert\Email::VALIDATION_MODE_STRICT)]
            #[Assert\NotBlank(
                normalizer: 'trim',
            )]
            #[Assert\NotBlank(message: 'user.email.required')]
            #[Assert\NotBlank(
                message: 'set_log.load_required',
                normalizer: 'trim',
            )]
            #[Assert\Range(min: 0, max: 200)]
            #[Assert\Range(notInRangeMessage: 'set_log.reps_range', min: 0, max: 200)]
            #[Assert\Image(maxSize: '2M', maxSizeMessage: 'profile.avatar.too_large')]
            #[Assert\Image(maxSizeMessage: 'profile.avatar.too_large', uploadIniSizeErrorMessage: 'profile.avatar.too_large')]
            PHP;

        self::assertSame([1, 2, 3, 11, 13], array_keys($this->defaultMessages($code, true)));
        self::assertSame([1, 2, 3, 13], array_keys($this->defaultMessages($code, false)), 'A Range outside src/Dto/ is left alone.');
    }

    /**
     * @return array<int, string> line => attribute, for each constraint left with Symfony's message
     */
    private function defaultMessages(string $code, bool $formData): array
    {
        preg_match_all(self::ATTRIBUTE, $code, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE);

        $found = [];
        foreach ($matches as $match) {
            [$attribute, $offset] = $match[0];
            $arguments = $match[2][0] ?? '';
            $missing = match ($match[1][0]) {
                'Range' => $formData && !str_contains($arguments, 'notInRangeMessage:'),
                'File', 'Image' => !str_contains($arguments, 'maxSizeMessage:') || !str_contains($arguments, 'uploadIniSizeErrorMessage:'),
                default => !preg_match('/\bmessage:/', $arguments),
            };
            if ($missing) {
                $found[substr_count($code, "\n", 0, $offset) + 1] = (string) preg_replace('/\s+/', ' ', $attribute);
            }
        }

        return $found;
    }
}
