<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Enum\Locale;
use App\Validator\ValidTempo;
use App\ValueObject\Tempo;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ValidTempoTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string|Tempo|null}>
     */
    public static function validValues(): iterable
    {
        yield 'empty (optional field)' => [''];
        yield 'null (optional field)' => [null];
        yield 'preset' => ['Control'];
        yield 'notation' => ['3-1-1-0'];
        yield 'already parsed' => [Tempo::fromString('paused')];
    }

    #[DataProvider('validValues')]
    public function testAcceptsTempos(string|Tempo|null $value): void
    {
        self::assertCount(0, $this->validator()->validate($value, new ValidTempo()));
    }

    /**
     * @return iterable<string, array{Locale, string}>
     */
    public static function messages(): iterable
    {
        yield 'fr' => [Locale::Fr, '"slow" n\'est pas un tempo valide : choisissez un tempo prédéfini ou une notation comme 3-1-1-0.'];
        yield 'en' => [Locale::En, '"slow" is not a valid tempo: pick a preset or use a notation such as 3-1-1-0.'];
    }

    #[DataProvider('messages')]
    public function testRejectsAnInvalidTempoWithATranslatedMessage(Locale $locale, string $message): void
    {
        $violations = self::getContainer()->get(LocaleSwitcher::class)
            ->runWithLocale($locale->value, fn (): ConstraintViolationListInterface => $this->validator()->validate('slow', new ValidTempo()));

        self::assertCount(1, $violations);
        self::assertSame(ValidTempo::INVALID_TEMPO_ERROR, $violations[0]->getCode());
        self::assertSame($message, $violations[0]->getMessage());
    }

    public function testWorksAsAPropertyAttribute(): void
    {
        $prescription = new class {
            #[ValidTempo]
            public string $tempo = '3-1';
        };

        self::assertCount(1, $this->validator()->validate($prescription));
    }

    private function validator(): ValidatorInterface
    {
        return self::getContainer()->get(ValidatorInterface::class);
    }
}
