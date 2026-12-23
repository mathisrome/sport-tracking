<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\VapidKeys;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Run once for a server (docs/production.md): new keys cut off the devices already subscribed until their next visit.
 */
#[AsCommand('app:push:create-keys', 'Prints a new pair of VAPID keys, to copy into the .env of the server')]
final class CreateVapidKeysCommand
{
    public function __invoke(OutputInterface $output): int
    {
        $keys = VapidKeys::create();
        $output->writeln(['VAPID_PUBLIC_KEY='.$keys['publicKey'], 'VAPID_PRIVATE_KEY='.$keys['privateKey']]);

        return Command::SUCCESS;
    }
}
