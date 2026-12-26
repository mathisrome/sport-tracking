<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\InactiveAccounts;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/**
 * Run every night by the production worker (docs/production.md).
 */
#[AsCommand('app:accounts:delete-inactive', 'Warns the accounts unused for almost two years, deletes those warned 30 days ago')]
#[AsPeriodicTask('1 day', from: '04:00')]
final readonly class DeleteInactiveAccountsCommand
{
    public function __construct(
        private InactiveAccounts $inactiveAccounts,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $deleted = $this->inactiveAccounts->delete();
        $warned = $this->inactiveAccounts->warn();
        $io->success(\sprintf('%d deleted, %d warned.', $deleted, $warned));

        return Command::SUCCESS;
    }
}
