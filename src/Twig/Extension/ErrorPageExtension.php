<?php

declare(strict_types=1);

namespace App\Twig\Extension;

use App\Service\ErrorPageLayout;
use Twig\Attribute\AsTwigFunction;

/**
 * Error pages in templates/bundles/TwigBundle/Exception/.
 */
final readonly class ErrorPageExtension
{
    public function __construct(
        private ErrorPageLayout $errorPageLayout,
    ) {
    }

    /**
     * {% extends error_layout(status_code) %}: the layout for this error and this user.
     */
    #[AsTwigFunction('error_layout')]
    public function layout(int $statusCode): string
    {
        return $this->errorPageLayout->template($statusCode);
    }
}
