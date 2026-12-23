<?php

declare(strict_types=1);

namespace App\Tests\Validator;

use App\Validator\PushEndpoint;
use App\Validator\PushEndpointValidator;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<PushEndpointValidator>
 */
final class PushEndpointTest extends ConstraintValidatorTestCase
{
    #[TestWith(['https://fcm.googleapis.com/fcm/send/c1KrmpTuRm8:APA91b-_x'])]
    #[TestWith(['https://updates.push.services.mozilla.com/wpush/v2/gAAAAAB=='])]
    #[TestWith(['https://web.push.apple.com/QGuKaf-x_1'])]
    #[TestWith(['https://wns2-par02p.notify.windows.com/w/?token=BQYAAAD%2fx%3d'])]
    public function testAPushServiceIsAccepted(string $endpoint): void
    {
        $this->validator->validate($endpoint, new PushEndpoint());

        $this->assertNoViolation();
    }

    #[TestWith([''])]
    #[TestWith([null])]
    #[TestWith(['http://fcm.googleapis.com/fcm/send/x'])]
    #[TestWith(['https://database:3306/'])]
    #[TestWith(['https://169.254.169.254/latest'])]
    #[TestWith(['https://fcm.googleapis.com.evil.test/x'])]
    #[TestWith(['https://evil.test/fcm.googleapis.com/'])]
    #[TestWith(['https://fcm.googleapis.com@evil.test/'])]
    #[TestWith(['https://fcm.googleapis.com:8080/x'])]
    #[TestWith(['https://evilpush.apple.com.test/x'])]
    #[TestWith(["https://fcm.googleapis.com/x\nHost: evil.test"])]
    public function testAnyOtherAddressIsRefused(?string $endpoint): void
    {
        $this->validator->validate($endpoint, new PushEndpoint());

        $this->buildViolation('This is not the address of a known push service.')->assertRaised();
    }

    protected function createValidator(): PushEndpointValidator
    {
        return new PushEndpointValidator();
    }
}
