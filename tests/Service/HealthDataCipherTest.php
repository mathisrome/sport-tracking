<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\HealthDataCipher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HealthDataCipherTest extends TestCase
{
    public function testAValueIsReadBackAndNeverWrittenTwiceTheSame(): void
    {
        $cipher = new HealthDataCipher(str_repeat('k', 32));

        foreach (['', '3', 'Épaule douloureuse 💪'] as $plain) {
            $encrypted = $cipher->encrypt($plain);
            self::assertSame($plain, $cipher->decrypt($encrypted));
            self::assertNotSame($encrypted, $cipher->encrypt($plain), 'Two equal ratings must not look alike.');
        }
    }

    public function testAValueItCannotAuthenticateIsRefused(): void
    {
        $cipher = new HealthDataCipher(str_repeat('k', 32));
        $encrypted = $cipher->encrypt('Mal au genou');
        $altered = $encrypted;
        $altered[20] = 'A' === $altered[20] ? 'B' : 'A';

        foreach ([
            'in clear' => 'Mal au genou',
            'cut' => substr($encrypted, 0, 20),
            'altered' => $altered,
            'another key' => new HealthDataCipher(str_repeat('x', 32))->encrypt('Mal au genou'),
        ] as $case => $value) {
            try {
                $cipher->decrypt($value);
                self::fail(\sprintf('Accepted a value %s.', $case));
            } catch (\RuntimeException $exception) {
                self::assertStringNotContainsString('genou', $exception->getMessage());
            }
        }
    }

    #[DataProvider('unusableKeys')]
    public function testAnUnusableKeyIsRefused(string $key): void
    {
        $this->expectExceptionMessageIsOrContains('HEALTH_DATA_KEY must be 32 random bytes');

        new HealthDataCipher($key);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableKeys(): iterable
    {
        yield 'empty' => [''];
        yield 'too short' => [str_repeat('k', 31)];
        yield 'too long' => [str_repeat('k', 33)];
    }
}
